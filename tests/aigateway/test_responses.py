#!/usr/bin/env python3
"""
Kiểm thử /v1/responses trên mọi loại upstream, upstream chỉ có Responses API và /v1/embeddings.

Chỉ dùng upstream giả. Chạy xong xóa upstream và model đã thêm. Tham số giống run_tests.py.
"""
import json
import re
import sys
import time

import run_tests as t

ADMIN = t.SITE + '/admin/index.php?language=vi&nv=' + t.ARGS.module + '&op='
MOCK = 'http://127.0.0.1:9100'
TOOLS = [{'type': 'function', 'name': 'get_weather', 'description': 'Thời tiết', 'parameters': {'type': 'object', 'properties': {'city': {'type': 'string'}}}}]
ASK = 'Dùng tool xem thời tiết'


def add(title, provider, models, base='/v1', **extra):
    data = {'save': 1, 'provider': provider, 'title': 'tresp ' + title, 'base_url': MOCK + base, 'api_key': 'sk-tresp', 'models': models,
            'priority': 1, 'weight': 1, 'timeout': 60, 'status': 1}
    r = t.admin_post('upstreams', dict(data, **extra))
    if r.get('status') != 'success':
        raise SystemExit('Không thêm được upstream: %s' % r)


def add_model(name):
    r = t.admin_post('models', {'action': 'save', 'model': name, 'title': name, 'vendor': 'test', 'price_input': '10', 'price_output': '20', 'price_cache_write': '0', 'price_cache_read': '1', 'context_window': 1000, 'is_public': 1, 'status': 1, 'weight': 1})
    if r.get('status') != 'success':
        raise SystemExit('Không thêm được model: %s' % r)


def ids(page, name):
    html = t.web.get(ADMIN + page).text
    if page == 'upstreams':
        # Mỗi upstream là một thẻ, nút xóa nằm sau tên
        cards = re.split(r'(?=aigw-provider aigw-provider-)', html)[1:]
        return [m.group(1) for card in cards if name in card for m in [re.search(r'data-aigw-action="delete" data-id="(\d+)"', card)] if m]
    return [m.group(1) for row in re.findall(r'<tr.*?</tr>', html, re.S) if name in row for m in [re.search(r'data-id="(\d+)"', row)] if m]


def clean():
    for page, name in (('upstreams', 'tresp '), ('models', 'tresp-')):
        for i in ids(page, name):
            t.admin_post(page, {'action': 'delete', 'id': i})


def events(r):
    return [(ev, json.loads(d)) for ev, d in t.sse(r) if d != '[DONE]']


def main():
    if not t.web_login():
        raise SystemExit('Không đăng nhập được')
    clean()
    key = t.front_post('keys', {'action': 'create', 'title': 'Test responses'}).get('key')

    def sent(path, body, stream=False, **kw):
        since = time.time()
        r = t.gw(path, dict(body, stream=True) if stream else body, key=key, stream=stream, **kw)
        r.content if not stream else None
        got = t.mock_entries(since)
        return r, (got[-1] if got else {'body': {}, 'headers': {}, 'path': '', 'query': ''})

    try:
        for m in ('tresp-chat', 'tresp-resp', 'tresp-early', 'tresp-emb', 'tresp-nousage', 'tresp-gem', 'tresp-nv', 'tresp-pplx'):
            add_model(m)
        add('chat', 'openai_compat', 'tresp-chat=mock-gpt')
        add('resp', 'responses_compat', 'tresp-resp=mock-r')
        add('early', 'responses_compat', 'tresp-early=mock-r', base='/earlyerr/v1')
        add('early2', 'responses_compat', 'tresp-early=mock-r', priority=5)

        for model, path in (('tresp-chat', '/v1/chat/completions'), ('mock-claude', '/v1/messages'), ('claude-3-haiku', '/invoke')):
            r, e = sent('/v1/responses', {'model': model, 'instructions': 'Gốc', 'input': 'Chào', 'max_output_tokens': 300})
            j = r.json()
            t.check(model + ': khách Responses không stream', j.get('object') == 'response' and t.TEXT in t.responses_text(r, False)[0] and j['status'] == 'completed' and j['usage']['output_tokens'] > 0 and path in e['path'], r.text)
            t.check(model + ': giữ chỉ dẫn và giới hạn', 'Gốc' in json.dumps(e['body'], ensure_ascii=False) and e['body'].get('max_tokens') == 300 and 'input' not in e['body'] and 'instructions' not in e['body'], e['body'])
            r, e = sent('/v1/responses', {'model': model, 'input': [{'role': 'user', 'content': [{'type': 'input_text', 'text': 'Chào'}]}]}, stream=True)
            ev = events(r)
            names = [d['type'] for _, d in ev]
            last = ev[-1][1] if ev else {}
            text = ''.join(d['delta'] for _, d in ev if d['type'] == 'response.output_text.delta')
            t.check(model + ': khách Responses stream', t.TEXT in text and names[:2] == ['response.created', 'response.in_progress'] and last.get('type') == 'response.completed' and last['response']['output'][0]['content'][0]['text'] == text, names)
            t.check(model + ': số token trong sự kiện cuối', last['response'].get('usage', {}).get('input_tokens', 0) > 0 and [d['sequence_number'] for _, d in ev] == list(range(1, len(ev) + 1)), last)
            r, e = sent('/v1/responses', {'model': model, 'input': ASK, 'tools': TOOLS}, stream=True)
            ev = events(r)
            args = ''.join(d['delta'] for _, d in ev if d['type'] == 'response.function_call_arguments.delta')
            out = ev[-1][1]['response']['output']
            t.check(model + ': gọi công cụ khi stream', json.loads(args) == {'city': 'Hà Nội'} and out[-1]['type'] == 'function_call' and out[-1]['name'] == 'get_weather' and out[-1]['arguments'] == args, ev[-1])

        hist = [{'type': 'message', 'role': 'user', 'content': 'a'}, {'type': 'reasoning', 'summary': [{'type': 'summary_text', 'text': 'nghĩ'}]},
                {'type': 'function_call', 'call_id': 'c1', 'name': 'get_weather', 'arguments': '{"city":"x"}'}, {'type': 'function_call_output', 'call_id': 'c1', 'output': 'nắng'}]
        r, e = sent('/v1/responses', {'model': 'tresp-chat', 'input': hist, 'tools': TOOLS + [{'type': 'web_search'}], 'store': False, 'include': ['x'], 'reasoning': {'effort': 'low'}, 'text': {'verbosity': 'low'}})
        b = e['body']
        t.check('lịch sử công cụ thành tin nhắn chat', [m['role'] for m in b['messages']] == ['user', 'assistant', 'tool'] and b['messages'][1]['tool_calls'][0]['id'] == 'c1' and b['messages'][1]['reasoning_content'] == 'nghĩ' and b['messages'][2]['content'] == 'nắng', b)
        t.check('bỏ công cụ dựng sẵn và trường riêng', len(b['tools']) == 1 and b['reasoning_effort'] == 'low' and not set(b) & {'store', 'include', 'text', 'reasoning'}, b)

        ns = [{'type': 'namespace', 'name': 'mcp', 'tools': [{'type': 'function', 'name': 'doc', 'parameters': {'type': 'object'}}]}, {'type': 'custom', 'name': 'patch', 'format': {'syntax': 'lark', 'definition': 'x'}}]
        r, e = sent('/v1/responses', {'model': 'tresp-chat', 'input': 'Chào', 'tools': ns, 'tool_choice': {'type': 'custom', 'name': 'patch'}})
        fn = [x['function'] for x in e['body']['tools']]
        t.check('nhóm công cụ và công cụ tự do', fn[0]['name'].startswith('ns_doc_') and fn[1]['name'] == 'patch' and fn[1]['parameters']['required'] == ['input'] and e['body']['tool_choice'] == {'type': 'function', 'function': {'name': 'patch'}}, e['body'])
        r, e = sent('/v1/responses', {'model': 'tresp-chat', 'input': 'Chào', 'tool_choice': {'type': 'function'}})
        t.check('tool_choice sai -> 400, không gọi upstream', r.status_code == 400 and e['path'] == '', r.text)

        # Upstream chỉ có Responses API
        r, e = sent('/v1/chat/completions', {'model': 'tresp-resp', 'messages': [{'role': 'system', 'content': 'Gốc'}, {'role': 'user', 'content': 'Chào'}], 'max_tokens': 9})
        b, j = e['body'], r.json()
        t.check('khách Chat gọi upstream Responses', t.TEXT in t.openai_text(r, False)[0] and j['usage'] == {'prompt_tokens': 100, 'completion_tokens': 25, 'total_tokens': 125, 'prompt_tokens_details': {'cached_tokens': 10}}, r.text)
        t.check('thân request Responses', e['path'] == '/v1/responses' and b['instructions'] == 'Gốc' and b['input'][0]['content'] == [{'type': 'input_text', 'text': 'Chào'}] and b['max_output_tokens'] == 9 and b['store'] is False and b['stream'] is True and b['model'] == 'mock-r', b)
        r, e = sent('/v1/chat/completions', {'model': 'tresp-resp', 'messages': [{'role': 'user', 'content': 'Chào'}], 'stream_options': {'include_usage': True}}, stream=True)
        txt, info = t.openai_text(r, True)
        t.check('khách Chat stream', t.TEXT in txt and info['done'] and info['usage']['prompt_tokens'] == 100, info)
        r, e = sent('/v1/chat/completions', {'model': 'tresp-resp', 'messages': [{'role': 'user', 'content': ASK}], 'tools': t.TOOLS_OA, 'tool_choice': {'type': 'function', 'function': {'name': 'get_weather'}}}, stream=True)
        ch = [json.loads(d)['choices'][0] for _, d in t.sse(r) if d != '[DONE]']
        args = ''.join(c['delta']['tool_calls'][0]['function'].get('arguments', '') for c in ch if c['delta'].get('tool_calls'))
        t.check('khách Chat gọi công cụ', json.loads(args) == {'city': 'Hà Nội'} and ch[-1]['finish_reason'] == 'tool_calls' and e['body']['tools'][0]['name'] == 'get_weather' and e['body']['tool_choice'] == {'type': 'function', 'name': 'get_weather'}, ch)
        msg = {'model': 'tresp-resp', 'max_tokens': 50, 'messages': [{'role': 'user', 'content': 'Chào'}]}
        r, e = sent('/v1/messages', msg)
        t.check('khách Anthropic gọi upstream Responses', t.TEXT in t.anthropic_text(r, False)[0] and r.json()['usage']['cache_read_input_tokens'] == 10, r.text)
        r, e = sent('/v1/messages', msg, stream=True)
        txt, info = t.anthropic_text(r, True)
        t.check('khách Anthropic stream', t.TEXT in txt and info['events'][0] == 'message_start' and info['events'][-1] == 'message_stop' and info['events'].count('message_stop') == 1, info)
        r, e = sent('/v1/messages', dict(msg, tools=t.TOOLS_AN, messages=[{'role': 'user', 'content': ASK}]))
        t.check('khách Anthropic gọi công cụ', r.json()['stop_reason'] == 'tool_use' and r.json()['content'][0]['input'] == {'city': 'Hà Nội'}, r.text)
        for stream in (False, True):
            r, e = sent('/v1/chat/completions', {'model': 'tresp-early', 'messages': [{'role': 'user', 'content': 'Chào'}]}, stream=stream)
            t.check('upstream Responses lỗi đầu luồng thì đổi upstream, stream=%s' % stream, t.TEXT in t.openai_text(r, stream)[0], r.status_code)
            for i in ids('upstreams', 'tresp early'):
                t.admin_post('upstreams', {'action': 'reset', 'id': i})
        r, e = sent('/v1/responses', {'model': 'tresp-resp', 'input': 'Chào', 'text': {'verbosity': 'low'}})
        t.check('cùng định dạng thì chuyển thẳng', e['body'] == {'model': 'mock-r', 'input': 'Chào', 'text': {'verbosity': 'low'}} and r.json()['id'] == 'resp_1', e['body'])
        r, e = sent('/v1/responses/compact', {'model': 'tresp-chat', 'input': 'Chào'})
        t.check('/v1/responses/compact', r.status_code == 200 and r.json().get('object') == 'response', r.text)
        add('openai', 'openai', 'tresp-pplx=gpt-5')
        r, e = sent('/v1/responses/compact', {'model': 'tresp-pplx', 'input': 'Chào'})
        t.check('OpenAI chính hãng: chuyển thẳng tới compact', e['path'] == '/v1/responses/compact' and e['body']['input'] == 'Chào', e)

        # Embeddings
        add('emb', 'openai_compat', 'tresp-emb=mock-embed\ntresp-nousage=mock-embed-nousage')
        r, e = sent('/v1/embeddings', {'model': 'tresp-emb', 'input': ['a', 'b'], 'dimensions': '256', 'user': 'x'})
        t.check('embeddings chuẩn OpenAI', len(r.json()['data']) == 2 and e['path'] == '/v1/embeddings' and e['body'] == {'model': 'mock-embed', 'input': ['a', 'b'], 'encoding_format': 'float', 'dimensions': 256}, e['body'])
        log = t.web.get(ADMIN + 'logs').text
        t.check('embeddings ghi nhật ký', 'embeddings' in log and 'tresp-emb' in log)
        r, e = sent('/v1/embeddings', {'model': 'tresp-nousage', 'input': 'x' * 350})
        t.check('không có số token vẫn trả kết quả', r.status_code == 200, r.text)
        t.check('thiếu input -> 400', t.gw('/v1/embeddings', {'model': 'tresp-emb'}, key=key).status_code == 400)
        t.check('model lạ -> 404', t.gw('/v1/embeddings', {'model': 'khong-co', 'input': 'a'}, key=key).status_code == 404)
        t.check('upstream Anthropic không có embeddings -> 404', t.gw('/v1/embeddings', {'model': 'mock-claude', 'input': 'a'}, key=key).status_code == 404)
        add('gem', 'gemini', 'tresp-gem=gemini-embedding-001', base='/v1beta/openai')
        r, e = sent('/v1/embeddings', {'model': 'tresp-gem', 'input': 'a', 'dimensions': 64})
        t.check('Gemini một chuỗi', r.json()['data'][0]['embedding'] == [0.3, 0.4] and e['path'] == '/v1beta/models/gemini-embedding-001:embedContent' and e['body']['outputDimensionality'] == 64 and e['headers'].get('x-goog-api-key') == 'sk-tresp' and e['query'] == '', e)
        r, e = sent('/v1/embeddings', {'model': 'tresp-gem', 'input': ['a', 'b']})
        t.check('Gemini nhiều chuỗi', [x['index'] for x in r.json()['data']] == [0, 1] and len(e['body']['requests']) == 2, r.text)
        add('nv', 'openai_compat', 'tresp-nv=nvidia/embed-qa-4', catalog='nvidia')
        r, e = sent('/v1/embeddings', {'model': 'tresp-nv', 'input': 'a'})
        t.check('NVIDIA thêm input_type', e['body'].get('input_type') == 'query', e['body'])

        form = t.web.get(ADMIN + 'upstreams&add=1').text
        data = json.loads(re.search(r'id="aigw-catalog-data">(.*?)</script>', form, re.S).group(1))
        t.check('danh mục có Voyage, Jina, Perplexity Agent', 'voyage-3-large' in data['voyage-ai']['models'] and 'jina-ai' in data and data['perplexity-agent']['format'] == 'responses' and 'aigw-pv-responses_compat' in form)
    finally:
        clean()
        m = re.search(r'Test responses.*?data-id="(\d+)"', t.web.get(ADMIN + 'keys').text, re.S)
        if m:
            t.admin_post('keys', {'action': 'delete', 'id': m.group(1)})
    passed = sum(1 for _, ok in t.RESULTS if ok)
    print('\nKết quả: %d/%d đạt' % (passed, len(t.RESULTS)))
    sys.exit(0 if passed == len(t.RESULTS) else 1)


if __name__ == '__main__':
    main()
