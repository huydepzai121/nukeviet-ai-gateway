#!/usr/bin/env python3
"""
Kiểm thử cổng chuẩn Gemini (/v1beta/models) và Ollama (/v1/api/chat, /v1/api/tags).

Chỉ dùng upstream giả. Chạy xong xóa upstream, model và khóa đã thêm. Tham số giống run_tests.py.
"""
import json
import re
import sys
import time

import requests

import run_tests as t
from test_catalog import ADMIN, MOCK, ids

ASK = 'Dùng tool xem thời tiết'
NAMES = ['tgem-tts', 'tgem-off', 'tgem-early', 'tgem/slash:free']


def upstream(title, models, base='/v1', provider='openai_compat', **extra):
    return t.admin_post('upstreams', dict({'save': 1, 'provider': provider, 'title': 'tgem ' + title, 'base_url': MOCK + base, 'api_key': 'sk-tgem-secret',
                                           'models': models, 'priority': 1, 'weight': 1, 'timeout': 60, 'status': 1}, **extra))


def model(name, kind='', unit=0):
    return t.admin_post('models', {'action': 'save', 'model': name, 'title': name, 'kind': kind, 'price_unit': unit, 'price_input': 0 if kind else 10, 'price_output': 0 if kind else 20, 'is_public': 1, 'status': 1})


def clean():
    for i in ids('upstreams', 'tgem '):
        t.admin_post('upstreams', {'action': 'delete', 'id': i})
    for i in set(sum([ids('models', '>' + n + '<') for n in NAMES], [])):
        t.admin_post('models', {'action': 'delete', 'id': i})
    for i in ids('combos', 'tgem-combo'):
        t.admin_post('combos', {'action': 'delete', 'id': i})


def main():
    if not t.web_login():
        raise SystemExit('Không đăng nhập được')
    clean()
    key = t.front_post('keys', {'action': 'create', 'title': 'Test gemini'}).get('key')

    def call(path, body, stream=False, **kw):
        since = time.time()
        r = requests.post(t.SITE + path, data=json.dumps(body), headers=dict({'Content-Type': 'application/json', 'x-goog-api-key': key}, **kw), stream=stream, timeout=60)
        out = [json.loads(d) for _, d in t.sse(r)] if stream else None
        got = t.mock_entries(since)
        return r, out, (got[-1] if got else {'body': {}, 'path': '', 'query': '', 'headers': {}})

    def text(chunks):
        return ''.join(p.get('text', '') for c in chunks for p in c['candidates'][0]['content']['parts'])

    try:
        model('tgem-early')
        model('tgem/slash:free')
        model('tgem-tts', 'tts', 0.5)
        upstream('chat', 'tgem/slash:free=mock-gpt')
        upstream('early', 'tgem-early=mock-gpt', '/earlyerr/v1')
        upstream('tts', 'tgem-tts=gemini-tts', '', 'gemini', catalog='gemini')
        gen = '/v1beta/models/%s:generateContent'
        hi = {'systemInstruction': {'parts': [{'text': 'Gốc'}]}, 'contents': [{'role': 'user', 'parts': [{'text': 'Chào'}, {'text': 'bạn'}]}, {'role': 'model', 'parts': [{'text': 'Vâng'}]}, {'parts': [{'text': 'Tiếp'}]}],
              'generationConfig': {'maxOutputTokens': 300, 'temperature': 0, 'topP': 0.5}}

        for m in ('mock-gpt', 'mock-claude', 'claude-3-haiku'):
            r, _, e = call(gen % m, hi)
            j = r.json()
            c = j['candidates'][0]
            t.check(m + ': Gemini không stream', r.status_code == 200 and c['content'] == {'role': 'model', 'parts': [{'text': c['content']['parts'][0]['text']}]} and t.TEXT in text([j]) and c['finishReason'] == 'STOP' and j['usageMetadata']['promptTokenCount'] > 0 and j['usageMetadata']['candidatesTokenCount'] > 0, r.text)
            r, ev, _ = call('/v1beta/models/%s:streamGenerateContent?alt=sse' % m, hi, stream=True)
            t.check(m + ': Gemini stream', t.TEXT in text(ev) and [('finishReason' in x['candidates'][0]) for x in ev].count(True) == 1 and ev[-1]['usageMetadata']['candidatesTokenCount'] > 0 and r.headers['Content-Type'].startswith('text/event-stream'), ev[-2:])
            tool = {'contents': [{'role': 'user', 'parts': [{'text': ASK}]}], 'tools': [{'functionDeclarations': [{'name': 'get_weather', 'parameters': {'type': 'OBJECT', 'properties': {'type': {'type': 'STRING'}, 'city': {'type': 'STRING'}}}}]}]}
            want = [{'functionCall': {'name': 'get_weather', 'args': {'city': 'Hà Nội'}}}]
            r, _, e = call(gen % m, tool)
            t.check(m + ': Gemini gọi công cụ', r.json()['candidates'][0]['content']['parts'] == want and '"type": "object"' in json.dumps(e['body']) and 'OBJECT' not in json.dumps(e['body']) and 'STRING' not in json.dumps(e['body']), (r.text, e['body']))
            r, ev, _ = call('/v1beta/models/%s:streamGenerateContent' % m, tool, stream=True)
            t.check(m + ': Gemini gọi công cụ, stream', ev[-1]['candidates'][0]['content']['parts'] == want, ev)

        r, _, e = call(gen % 'mock-gpt', hi)
        t.check('Đổi hội thoại sang Chat Completions', e['body']['messages'] == [{'role': 'system', 'content': 'Gốc'}, {'role': 'user', 'content': 'Chào\nbạn'}, {'role': 'assistant', 'content': 'Vâng'}, {'role': 'user', 'content': 'Tiếp'}] and e['body']['max_tokens'] == 300 and e['body']['temperature'] == 0 and e['body']['top_p'] == 0.5, e['body'])
        back = {'contents': [{'role': 'model', 'parts': [{'functionCall': {'name': 'a', 'args': {}}}, {'functionCall': {'name': 'a', 'args': {'x': 1}}}]},
                             {'role': 'user', 'parts': [{'functionResponse': {'name': 'a', 'response': {'result': 'một'}}}, {'functionResponse': {'name': 'a', 'response': {'v': 2}}}, {'text': 'Xem ảnh'}, {'inline_data': {'mime_type': 'image/png', 'data': 'QUJD'}}]}]}
        r, _, e = call(gen % 'mock-gpt', back)
        ms = e['body']['messages']
        t.check('Kết quả công cụ ghép đúng lần gọi, giữ ảnh', [c['id'] for c in ms[0]['tool_calls']] == [ms[1]['tool_call_id'], ms[2]['tool_call_id']] == ['call_a', 'call_a_2'] and ms[0]['tool_calls'][0]['function']['arguments'] == '{}'
                and ms[1]['content'] == '"một"' and ms[3]['content'][1]['image_url']['url'] == 'data:image/png;base64,QUJD', ms)
        r, _, _ = call('/v1beta/models/tgem/slash:free:generateContent', hi)
        t.check('Tên model có / và :', r.status_code == 200, r.text)
        r, _, _ = call(gen % 'gemini/mock-gpt', hi)
        t.check('Bỏ tiền tố gemini/', r.status_code == 200, r.text)
        r, _, _ = call('/v1' + gen % 'mock-gpt', hi)
        t.check('Gọi qua /v1/v1beta', r.status_code == 200 and 'candidates' in r.json(), r.text)
        r = requests.post(t.SITE + gen % 'mock-gpt' + '?key=' + key, json=hi, timeout=60)
        t.check('Khóa trong ?key=', r.status_code == 200, r.text)
        r = requests.post(t.SITE + gen % 'mock-gpt', json=hi, timeout=60)
        t.check('Thiếu khóa bị từ chối', r.status_code == 401 and 'error' in r.json(), r.text)
        r, _, _ = call(gen % 'khong-co', hi)
        t.check('Model lạ trả 404', r.status_code == 404 and 'error' in r.json(), r.text)
        r, _, _ = call('/v1beta/models/tgem-early:streamGenerateContent', hi)
        t.check('Lỗi đầu luồng trả mã lỗi', r.status_code >= 500 and 'error' in r.json(), r.text)
        r = requests.get(t.SITE + '/v1beta/models?key=' + key, timeout=60)
        names = [x['name'] for x in r.json()['models']]
        t.check('Danh sách model Gemini', 'models/mock-gpt' in names and 'models/tgem-tts' not in names and 'streamGenerateContent' in r.json()['models'][0]['supportedGenerationMethods'], r.text[:500])

        say = {'contents': [{'parts': [{'text': 'Xin chào'}]}], 'generationConfig': {'responseModalities': ['AUDIO'], 'speechConfig': {'voiceConfig': {}}}}
        r, _, e = call(gen % 'tgem-tts', say)
        t.check('Giọng nói Gemini chuyển thẳng', r.status_code == 200 and 'inlineData' in r.text and e['path'].endswith('/gemini-tts:generateContent') and e['body'] == say and e['headers']['x-goog-api-key'] == 'sk-tgem-secret' and 'key=' not in e['query'], (r.text[:300], e))
        t.check('Giữ {} rỗng khi chuyển thẳng', e['body']['generationConfig']['speechConfig']['voiceConfig'] == {}, e['body'])

        t.admin_post('combos', {'action': 'save', 'name': 'tgem-combo', 'title': 'tgem-combo', 'strategy': 'fallback', 'models': 'tgem-early\nmock-gpt', 'is_public': 1, 'status': 1})
        _, ev, _ = call('/v1beta/models/tgem-combo:streamGenerateContent', hi, stream=True)
        t.check('Combo dự phòng qua cổng Gemini', t.TEXT in text(ev), ev[:2])

        chat = {'model': 'mock-gpt', 'messages': [{'role': 'user', 'content': 'Chào'}], 'options': {'num_predict': 200, 'temperature': 0.2, 'num_ctx': 4096}, 'keep_alive': '5m'}
        for m in ('mock-gpt', 'mock-claude', 'claude-3-haiku'):
            r, _, e = call('/v1/api/chat', dict(chat, model=m))
            ls = [json.loads(x) for x in r.text.splitlines()]
            t.check(m + ': Ollama mặc định stream', r.headers['Content-Type'] == 'application/x-ndjson' and t.TEXT in ''.join(x['message']['content'] for x in ls) and [x['done'] for x in ls].count(True) == 1 and ls[-1]['done'] and ls[-1]['eval_count'] > 0, r.text[-600:])
            r, _, e = call('/v1/api/chat', dict(chat, model=m, stream=False))
            t.check(m + ': Ollama không stream', t.TEXT in r.json()['message']['content'] and r.json()['done'] is True and e['body']['max_tokens'] == 200 and 'options' not in e['body'], (r.text, e['body']))
            r, _, _ = call('/v1/api/chat', dict(chat, model=m, messages=[{'role': 'user', 'content': ASK}], tools=[{'type': 'function', 'function': {'name': 'get_weather', 'parameters': {'type': 'object', 'properties': {}}}}]))
            ls = [json.loads(x) for x in r.text.splitlines()]
            t.check(m + ': Ollama gọi công cụ', ls[-1]['message'].get('tool_calls') == [{'function': {'name': 'get_weather', 'arguments': {'city': 'Hà Nội'}}}] and ls[-1]['done'], r.text)
        hist = [{'role': 'user', 'content': 'Ảnh gì', 'images': ['/9j/AA']}, {'role': 'assistant', 'content': '', 'tool_calls': [{'function': {'name': 'a', 'arguments': {'x': 1}}}, {'function': {'name': 'b', 'arguments': {}}}]},
                {'role': 'tool', 'tool_name': 'b', 'content': 'B'}, {'role': 'tool', 'tool_name': 'a', 'content': 'A'}]
        r, _, e = call('/v1/api/chat', dict(chat, messages=hist, stream=False))
        ms = e['body']['messages']
        t.check('Ollama: ảnh và lịch sử công cụ', ms[0]['content'][1]['image_url']['url'] == 'data:image/jpeg;base64,/9j/AA' and ms[1]['tool_calls'][0]['function']['arguments'] == '{"x":1}'
                and ms[2]['tool_call_id'] == ms[1]['tool_calls'][1]['id'] and ms[3]['tool_call_id'] == ms[1]['tool_calls'][0]['id'], ms)
        r, _, _ = call('/v1/api/chat', dict(chat, model='khong-co'))
        t.check('Ollama: lỗi đúng dạng', r.status_code == 404 and isinstance(r.json()['error'], str), r.text)
        r = requests.get(t.SITE + '/v1/api/tags', headers={'Authorization': 'Bearer ' + key}, timeout=60)
        t.check('Ollama: danh sách model', 'mock-gpt' in [x['name'] for x in r.json()['models']], r.text[:300])
        r = t.gw('/v1/chat/completions', {'model': 'mock-gpt', 'messages': chat['messages'], 'stream': True}, key=key, stream=True)
        t.check('Chat Completions không đổi', t.sse(r)[-1][1] == '[DONE]')
    finally:
        clean()
        m = re.search(r'Test gemini.*?data-id="(\d+)"', t.web.get(ADMIN + 'keys').text, re.S)
        if m:
            t.admin_post('keys', {'action': 'delete', 'id': m.group(1)})
    passed = sum(1 for _, ok in t.RESULTS if ok)
    print('\nKết quả: %d/%d đạt' % (passed, len(t.RESULTS)))
    sys.exit(0 if passed == len(t.RESULTS) else 1)


if __name__ == '__main__':
    main()
