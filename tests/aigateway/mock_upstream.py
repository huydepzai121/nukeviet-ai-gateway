#!/usr/bin/env python3
"""
Upstream giả để thử AI Gateway, không gọi nhà cung cấp thật.

Hỗ trợ:
  OpenAI:    GET /v1/models, POST /v1/chat/completions, POST /v1/responses, POST /v1/embeddings, POST /v1/systemone
  Gemini:    POST /v1beta/models/{id}:embedContent, :batchEmbedContents
  Anthropic: POST /v1/messages, POST /v1/messages/count_tokens
  Khác:      ảnh, giọng nói, video, tìm kiếm web theo đường dẫn của OpenAI, Gemini, ElevenLabs, Tavily, xAI
  Vertex AI: POST /token, POST /v1/projects/{dự án}/... (chat và video Veo)
  Bedrock:   POST /model/{id}/invoke, POST /model/{id}/invoke-with-response-stream (AWS event stream)

Tiền tố đường dẫn để giả lập sự cố (đặt trong Base URL của upstream):
  /fail503/...  luôn trả 503        /fail429/...  luôn trả 429
  /fail500/...  luôn trả 500
  /fail401/...  luôn trả 401        /earlyerr/... stream trả lỗi ngay đầu luồng
  /slow/...     chờ 2 giây rồi mới trả lời
  /empty/...    trả 200 nhưng không có nội dung (chỉ OpenAI chat)
  /flaky/...    trả 503, gọi lại cùng nội dung trong 5 giây thì trả lời bình thường
  /bad400/...   luôn trả 400, từ chối chính request đó

Mỗi request được ghi vào file JSONL (--log) để script kiểm tra đọc lại.
Chạy: python3 mock_upstream.py --port 9100 --log /tmp/mock.jsonl
"""
import argparse
import base64
import binascii
import json
import re
import struct
import sys
import time
from urllib.parse import parse_qs
from http.server import BaseHTTPRequestHandler, ThreadingHTTPServer

LOG = None
PNG = b'\x89PNG\r\n\x1a\n' + b'\0' * 200
REPLY = 'Xin chào từ upstream giả!'


def log(entry):
    if LOG:
        with open(LOG, 'a', encoding='utf-8') as f:
            f.write(json.dumps(entry, ensure_ascii=False) + '\n')


def wants_tool(body):
    return bool(body.get('tools')) and 'tool' in json.dumps(body.get('messages', body.get('input', '')), ensure_ascii=False).lower()


def eventstream_message(headers, payload):
    hb = b''
    for k, v in headers.items():
        kb, vb = k.encode(), v.encode()
        hb += struct.pack('>B', len(kb)) + kb + b'\x07' + struct.pack('>H', len(vb)) + vb
    total = 12 + len(hb) + len(payload) + 4
    prelude = struct.pack('>II', total, len(hb))
    prelude += struct.pack('>I', binascii.crc32(prelude) & 0xffffffff)
    msg = prelude + hb + payload
    return msg + struct.pack('>I', binascii.crc32(msg) & 0xffffffff)


class H(BaseHTTPRequestHandler):
    protocol_version = 'HTTP/1.1'
    failed = {}

    def log_message(self, *a):
        pass

    # ---- tiện ích ----
    def send_json(self, code, obj):
        data = json.dumps(obj, ensure_ascii=False).encode()
        self.send_response(code)
        self.send_header('Content-Type', 'application/json')
        self.send_header('Content-Length', str(len(data)))
        self.end_headers()
        self.wfile.write(data)

    def start_stream(self, ctype='text/event-stream'):
        self.send_response(200)
        self.send_header('Content-Type', ctype)
        self.send_header('Transfer-Encoding', 'chunked')
        self.end_headers()

    def chunk(self, data):
        if isinstance(data, str):
            data = data.encode()
        self.wfile.write(b'%x\r\n%s\r\n' % (len(data), data))
        self.wfile.flush()

    def end_stream(self):
        self.wfile.write(b'0\r\n\r\n')
        self.wfile.flush()

    def sse(self, event, obj):
        s = ''
        if event:
            s += 'event: ' + event + '\n'
        s += 'data: ' + (obj if isinstance(obj, str) else json.dumps(obj, ensure_ascii=False)) + '\n\n'
        self.chunk(s)

    # ---- định tuyến ----
    def route(self, method):
        path = self.path.split('?')[0]
        mode = ''
        for m in ('fail500', 'fail503', 'fail429', 'fail401', 'earlyerr', 'slow', 'empty', 'bad400', 'flaky'):
            if path.startswith('/' + m + '/'):
                mode = m
                path = path[len(m) + 1:]
        length = int(self.headers.get('Content-Length') or 0)
        raw = self.rfile.read(length) if length else b''
        try:
            body = json.loads(raw) if raw else {}
        except ValueError:
            body = {}
        if raw and not body:
            body = {'_raw': (raw if len(raw) < 4000 else raw[:1000] + raw[-3000:]).decode('latin-1')}
        log({'t': time.time(), 'method': method, 'path': path, 'query': self.path.partition('?')[2], 'mode': mode, 'headers': {k.lower(): v for k, v in self.headers.items()}, 'body': body})

        if mode == 'flaky':
            again = time.time() - H.failed.pop(raw, 0) < 5
            mode = '' if again else 'fail503'
            if not again:
                H.failed[raw] = time.time()
        if mode == 'slow':
            time.sleep(2)
        if mode == 'fail503':
            return self.send_json(503, {'error': {'message': 'upstream overloaded (mock)', 'type': 'server_error'}})
        if mode == 'fail500':
            return self.send_json(500, {'error': {'message': 'internal error (mock)', 'type': 'server_error'}})
        if mode == 'bad400':
            return self.send_json(400, {'error': {'message': 'unsupported parameter (mock)', 'type': 'invalid_request_error'}})
        if mode == 'fail429':
            return self.send_json(429, {'error': {'message': 'rate limited (mock)', 'type': 'rate_limit_error'}})
        if mode == 'fail401':
            return self.send_json(401, {'error': {'message': 'invalid api key (mock)', 'type': 'authentication_error'}})

        if method == 'GET' and path.rstrip('/') in ('/v1/models', '/models'):
            return self.send_json(200, {'object': 'list', 'data': [{'id': 'mock-gpt', 'object': 'model'}, {'id': 'mock-claude', 'object': 'model'}]})
        if path == '/token':
            form = parse_qs(raw.decode())
            return self.send_json(200, {'access_token': 'ya29.' + form['grant_type'][0][-10:], 'expires_in': 3600})
        if path.endswith('/chat/completions'):
            return self.openai_chat(body, mode)
        if path.endswith('/responses') or path.endswith('/responses/compact'):
            return self.openai_responses(body, mode)
        if path.endswith('/embeddings'):
            texts = body.get('input') if isinstance(body.get('input'), list) else [body.get('input')]
            out = {'object': 'list', 'model': body.get('model'), 'data': [{'object': 'embedding', 'index': i, 'embedding': [0.1, 0.2]} for i in range(len(texts))]}
            if body.get('model') != 'mock-embed-nousage':
                out['usage'] = {'prompt_tokens': 700, 'total_tokens': 700}
            return self.send_json(200, out)
        if path.endswith(':embedContent'):
            return self.send_json(200, {'embedding': {'values': [0.3, 0.4]}})
        if path.endswith(':batchEmbedContents'):
            return self.send_json(200, {'embeddings': [{'values': [0.3, 0.4]} for _ in body.get('requests', [])]})
        if self.media(method, path, body):
            return None
        if path.endswith('/systemone'):
            # Câu hỏi có "dùng <model> <độ tin cậy>" thì chọn đúng model đó
            m = re.search(r'dùng (\S+) ([\d.]+)', str(body.get('state')))
            names = list((((body.get('questions') or {}).get('route') or {}).get('criteria') or {}).keys())
            route = {'type': 'choice', 'choice': m.group(1) if m else 'khong-ro', 'confidence': float(m.group(2)) if m else 0.1,
                     'probabilities': {n: i / 100 for i, n in enumerate(names)}}
            return self.send_json(200, {'answers': {'route': route}, 'usage': {'input_tokens': 100, 'output_tokens': 10}})
        if path.endswith('/messages/count_tokens'):
            return self.send_json(200, {'input_tokens': 42})
        if path.endswith('/messages'):
            return self.anthropic(body, mode)
        if path.startswith('/model/'):
            return self.bedrock(path, body, mode)
        return self.send_json(404, {'error': {'message': 'not found: ' + path}})

    def do_GET(self):
        self.route('GET')

    def do_POST(self):
        self.route('POST')

    # ---- ảnh, giọng nói, video, tìm kiếm ----
    def send_audio(self, data, ctype='audio/mpeg'):
        self.send_response(200)
        self.send_header('Content-Type', ctype)
        self.send_header('Content-Length', str(len(data)))
        self.end_headers()
        self.wfile.write(data)

    def media(self, method, path, body):
        b64 = base64.b64encode(PNG).decode()
        if path.endswith('/images/generations'):
            n = int(body.get('n') or 1)
            out = {'created': 1, 'data': [{'b64_json': b64} for _ in range(n)]}
            if body.get('model') == 'mock-image-token':
                out['usage'] = {'input_tokens': 50, 'output_tokens': 1000, 'total_tokens': 1050}
            self.send_json(200, out)
        elif path.endswith('/audio/speech') or '/text-to-speech/' in path:
            self.send_audio(b'ID3' + b'\0' * 2000)
        elif path.endswith('/audio/transcriptions'):
            self.send_json(200, {'text': 'xin chào', 'duration': 90})
        elif path.endswith(':generateContent'):
            if 'google_search' in json.dumps(body):
                self.send_json(200, {'candidates': [{'content': {'parts': [{'text': 'Trả lời'}]}, 'groundingMetadata': {'groundingChunks': [{'web': {'uri': 'https://vi.example/1', 'title': 'Một'}}]}}], 'usageMetadata': {'promptTokenCount': 10, 'totalTokenCount': 60}})
            elif 'AUDIO' in json.dumps(body):
                self.send_json(200, {'candidates': [{'content': {'parts': [{'inlineData': {'data': base64.b64encode(b'\0' * 4800).decode()}}]}}]})
            else:
                self.send_json(200, {'candidates': [{'content': {'parts': [{'inlineData': {'data': b64}}]}}], 'usageMetadata': {'promptTokenCount': 10, 'candidatesTokenCount': 1290}})
        elif method == 'POST' and re.search(r'/videos/(generations|edits|extensions)$', path):
            self.send_json(200, {'request_id': 'job-1'})
        elif method == 'GET' and '/videos/' in path:
            self.send_json(200, {'status': 'done', 'video': {'url': 'https://video.example/1.mp4'}})
        elif path.endswith(':predictLongRunning'):
            self.send_json(200, {'name': path[4:].split(':')[0] + '/operations/op-1'})
        elif path.endswith(':fetchPredictOperation'):
            self.send_json(200, {'name': body.get('operationName'), 'done': True, 'response': {'videos': [{'bytesBase64Encoded': 'AAAA', 'mimeType': 'video/mp4'}]}})
        elif path == '/v1/voices':
            self.send_json(200, {'voices': [{'voice_id': 'v1', 'name': 'An', 'labels': {'language': 'vi', 'gender': 'female'}}, {'voice_id': 'v2', 'name': 'Bob', 'labels': {'language': 'en'}}]})
        elif path == '/search':
            self.send_json(200, {'results': [{'title': 'Kết quả', 'url': 'https://www.example.com/a?x=1', 'content': 'Đoạn trích', 'score': 0.9, 'raw_content': 'Toàn văn'}]})
        elif path == '/extract':
            self.send_json(200, {'results': [{'raw_content': 'Nội dung trang web'}]})
        else:
            return False
        return True

    # ---- OpenAI chat ----
    def openai_chat(self, body, mode):
        model = body.get('model', 'mock')
        tool = wants_tool(body)
        usage = {'prompt_tokens': 120, 'completion_tokens': 30, 'total_tokens': 150, 'prompt_tokens_details': {'cached_tokens': 20}}
        if not body.get('stream'):
            msg = {'role': 'assistant', 'content': None if tool else REPLY}
            if tool:
                msg['tool_calls'] = [{'id': 'call_1', 'type': 'function', 'function': {'name': 'get_weather', 'arguments': '{"city":"Hà Nội"}'}}]
            if mode == 'empty':
                msg = {'role': 'assistant', 'content': ''}
            return self.send_json(200, {'id': 'chatcmpl-1', 'object': 'chat.completion', 'created': int(time.time()), 'model': model,
                                        'choices': [{'index': 0, 'message': msg, 'finish_reason': None if mode == 'empty' else 'tool_calls' if tool else 'stop'}], 'usage': usage})
        self.start_stream()
        if mode == 'earlyerr':
            self.sse(None, {'error': {'message': 'boom before output (mock)', 'type': 'server_error'}})
            return self.end_stream()
        base = {'id': 'chatcmpl-1', 'object': 'chat.completion.chunk', 'created': int(time.time()), 'model': model}
        self.sse(None, dict(base, choices=[{'index': 0, 'delta': {'role': 'assistant', 'content': ''}, 'finish_reason': None}]))
        if mode == 'empty':
            pass
        elif tool:
            self.sse(None, dict(base, choices=[{'index': 0, 'delta': {'tool_calls': [{'index': 0, 'id': 'call_1', 'type': 'function', 'function': {'name': 'get_weather', 'arguments': ''}}]}, 'finish_reason': None}]))
            for part in ('{"city":', '"Hà Nội"}'):
                self.sse(None, dict(base, choices=[{'index': 0, 'delta': {'tool_calls': [{'index': 0, 'function': {'arguments': part}}]}, 'finish_reason': None}]))
        else:
            for w in REPLY.split(' '):
                self.sse(None, dict(base, choices=[{'index': 0, 'delta': {'content': w + ' '}, 'finish_reason': None}]))
        self.sse(None, dict(base, choices=[{'index': 0, 'delta': {}, 'finish_reason': 'tool_calls' if tool else 'stop'}]))
        if (body.get('stream_options') or {}).get('include_usage'):
            self.sse(None, dict(base, choices=[], usage=usage))
        self.sse(None, '[DONE]')
        self.end_stream()

    # ---- OpenAI responses ----
    def openai_responses(self, body, mode):
        model = body.get('model', 'mock')
        usage = {'input_tokens': 100, 'output_tokens': 25, 'total_tokens': 125, 'input_tokens_details': {'cached_tokens': 10}}
        out = [{'type': 'message', 'id': 'msg_1', 'role': 'assistant', 'status': 'completed', 'content': [{'type': 'output_text', 'text': REPLY, 'annotations': []}]}]
        tool = wants_tool(body)
        if tool:
            out = [{'type': 'function_call', 'id': 'fc_1', 'call_id': 'call_1', 'name': 'get_weather', 'arguments': '{"city":"Hà Nội"}'}]
        resp = {'id': 'resp_1', 'object': 'response', 'created_at': int(time.time()), 'status': 'completed', 'model': model, 'output': out, 'usage': usage}
        if not body.get('stream'):
            return self.send_json(200, resp)
        self.start_stream()
        self.sse('response.created', {'type': 'response.created', 'response': dict(resp, status='in_progress', output=[], usage=None)})
        if mode == 'earlyerr':
            self.sse('response.failed', {'type': 'response.failed', 'response': dict(resp, status='failed', output=[], error={'code': 'server_error', 'message': 'boom before output (mock)'})})
            return self.end_stream()
        self.sse('response.output_item.added', {'type': 'response.output_item.added', 'output_index': 0, 'item': dict(out[0], arguments='') if tool else dict(out[0], content=[])})
        if tool:
            for part in ('{"city":', '"Hà Nội"}'):
                self.sse('response.function_call_arguments.delta', {'type': 'response.function_call_arguments.delta', 'item_id': 'fc_1', 'output_index': 0, 'delta': part})
        else:
            for w in REPLY.split(' '):
                self.sse('response.output_text.delta', {'type': 'response.output_text.delta', 'item_id': 'msg_1', 'output_index': 0, 'content_index': 0, 'delta': w + ' '})
        self.sse('response.output_item.done', {'type': 'response.output_item.done', 'output_index': 0, 'item': out[0]})
        self.sse('response.completed', {'type': 'response.completed', 'response': resp})
        self.end_stream()

    # ---- Anthropic ----
    def anthropic_events(self, body):
        model = body.get('model', 'mock')
        tool = wants_tool(body)
        ev = [('message_start', {'type': 'message_start', 'message': {'id': 'msg_1', 'type': 'message', 'role': 'assistant', 'model': model, 'content': [], 'stop_reason': None,
                                                                      'usage': {'input_tokens': 80, 'output_tokens': 1, 'cache_creation_input_tokens': 15, 'cache_read_input_tokens': 25}}})]
        if tool:
            ev.append(('content_block_start', {'type': 'content_block_start', 'index': 0, 'content_block': {'type': 'tool_use', 'id': 'toolu_1', 'name': 'get_weather', 'input': {}}}))
            for part in ('{"city":', '"Hà Nội"}'):
                ev.append(('content_block_delta', {'type': 'content_block_delta', 'index': 0, 'delta': {'type': 'input_json_delta', 'partial_json': part}}))
        else:
            ev.append(('content_block_start', {'type': 'content_block_start', 'index': 0, 'content_block': {'type': 'text', 'text': ''}}))
            for w in REPLY.split(' '):
                ev.append(('content_block_delta', {'type': 'content_block_delta', 'index': 0, 'delta': {'type': 'text_delta', 'text': w + ' '}}))
        ev.append(('content_block_stop', {'type': 'content_block_stop', 'index': 0}))
        ev.append(('message_delta', {'type': 'message_delta', 'delta': {'stop_reason': 'tool_use' if tool else 'end_turn', 'stop_sequence': None}, 'usage': {'output_tokens': 40}}))
        ev.append(('message_stop', {'type': 'message_stop'}))
        return ev

    def anthropic_message(self, body):
        tool = wants_tool(body)
        content = [{'type': 'tool_use', 'id': 'toolu_1', 'name': 'get_weather', 'input': {'city': 'Hà Nội'}}] if tool else [{'type': 'text', 'text': REPLY}]
        return {'id': 'msg_1', 'type': 'message', 'role': 'assistant', 'model': body.get('model', 'mock'), 'content': content,
                'stop_reason': 'tool_use' if tool else 'end_turn', 'stop_sequence': None,
                'usage': {'input_tokens': 80, 'output_tokens': 40, 'cache_creation_input_tokens': 15, 'cache_read_input_tokens': 25}}

    def anthropic(self, body, mode):
        if not body.get('stream'):
            return self.send_json(200, self.anthropic_message(body))
        self.start_stream()
        if mode == 'earlyerr':
            self.sse('error', {'type': 'error', 'error': {'type': 'overloaded_error', 'message': 'Overloaded (mock)'}})
            return self.end_stream()
        for name, data in self.anthropic_events(body):
            self.sse(name, data)
        self.end_stream()

    # ---- Bedrock ----
    def bedrock(self, path, body, mode):
        auth = self.headers.get('Authorization', '')
        if not (auth.startswith('AWS4-HMAC-SHA256 Credential=') or auth.startswith('Bearer ')):
            return self.send_json(403, {'message': 'Missing authentication (mock)'})
        if 'anthropic_version' not in body:
            return self.send_json(400, {'message': 'anthropic_version missing (mock)'})
        if path.endswith('/invoke'):
            return self.send_json(200, self.anthropic_message(body))
        self.start_stream('application/vnd.amazon.eventstream')
        hdr = {':event-type': 'chunk', ':content-type': 'application/json', ':message-type': 'event'}
        for _, data in self.anthropic_events(body):
            if data['type'] == 'message_stop':
                data['amazon-bedrock-invocationMetrics'] = {'inputTokenCount': 80, 'outputTokenCount': 40}
            payload = json.dumps({'bytes': base64.b64encode(json.dumps(data).encode()).decode()}).encode()
            self.chunk(eventstream_message(hdr, payload))
        self.end_stream()


if __name__ == '__main__':
    ap = argparse.ArgumentParser()
    ap.add_argument('--port', type=int, default=9100)
    ap.add_argument('--log', default='')
    a = ap.parse_args()
    LOG = a.log or None
    srv = ThreadingHTTPServer(('127.0.0.1', a.port), H)
    print('mock upstream on 127.0.0.1:%d' % a.port, file=sys.stderr)
    srv.serve_forever()
