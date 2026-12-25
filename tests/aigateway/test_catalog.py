#!/usr/bin/env python3
"""
Kiểm thử danh mục nhà cung cấp của AI Gateway: biểu mẫu upstream, bảng giá, cách sửa request theo từng nhà cung cấp.

Địa chỉ trong danh mục được thay bằng upstream giả, không gọi ra ngoài. Chạy xong xóa upstream và model đã thêm.
Tham số giống run_tests.py.
"""
import json
import re
import sys
import time

import run_tests as t

ADMIN = t.SITE + '/admin/index.php?language=vi&nv=' + t.ARGS.module + '&op='
MOCK = 'http://127.0.0.1:9100'


def add(catalog, models, **extra):
    data = {'save': 1, 'catalog': catalog, 'provider': 'openai_compat', 'title': 'tcat ' + catalog, 'base_url': MOCK + '/v1',
            'api_key': 'sk-tcat', 'models': models, 'priority': 1, 'weight': 1, 'timeout': 60, 'status': 1, 'add_models': 1}
    return t.admin_post('upstreams', dict(data, **extra))


def ids(page, name):
    html = t.web.get(ADMIN + page).text
    if page == 'upstreams':
        # Mỗi upstream là một thẻ, nút xóa nằm sau tên
        cards = re.split(r'(?=aigw-provider aigw-provider-)', html)[1:]
        return [m.group(1) for card in cards if name in card for m in [re.search(r'data-aigw-action="delete" data-id="(\d+)"', card)] if m]
    return [m.group(1) for row in re.findall(r'<tr.*?</tr>', html, re.S) if name in row for m in [re.search(r'data-id="(\d+)"', row)] if m]


def clean():
    for page, name in (('upstreams', 'tcat '), ('models', 'tcat-')):
        for i in ids(page, name):
            t.admin_post(page, {'action': 'delete', 'id': i})


def main():
    if not t.web_login():
        raise SystemExit('Không đăng nhập được')
    clean()
    key = t.front_post('keys', {'action': 'create', 'title': 'Test catalog'}).get('key')

    def sent(path, body):
        since = time.time()
        r = t.gw(path, body, key=key)
        got = t.mock_entries(since)
        return r, (got[-1] if got else {'body': {}, 'headers': {}, 'path': '', 'query': ''})

    def chat(model, **extra):
        return sent('/v1/chat/completions', dict({'model': model, 'messages': [{'role': 'user', 'content': 'Chào'}]}, **extra))
    try:
        form = t.web.get(ADMIN + 'upstreams&add=1').text
        data = json.loads(re.search(r'id="aigw-catalog-data">(.*?)</script>', form, re.S).group(1))
        t.check('biểu mẫu có danh mục', len(data) > 50 and data['deepseek']['base'] == 'https://api.deepseek.com', len(data))
        t.check('địa chỉ còn dấu ngoặc nhọn bị từ chối', add('cloudflare-ai', 'x', base_url='').get('input') == 'base_url')
        t.check('thiếu khóa bị từ chối', add('groq', 'x', api_key='').get('input') == 'api_key')

        r = add('deepseek', 'tcat-ds=deepseek-v4-flash\ntcat-vague=mo-hinh-la\ndeepseek-v4-pro-max=deepseek-v4-pro')
        t.check('lưu và thêm model vào bảng giá', r.get('status') == 'success' and 'Đã thêm' in r.get('mess', ''), r)
        html = t.web.get(ADMIN + 'models').text
        t.check('giá lấy theo bảng tham khảo', 'tcat-ds' in html and '0.14' in html)
        r, e = chat('tcat-vague')
        t.check('model chưa rõ giá đang tắt', r.status_code == 404, r.text)

        r, e = chat('tcat-ds', reasoning_effort='low', stream_options={'include_usage': True})
        b = e['body']
        t.check('DeepSeek: đổi cách ghi mức suy nghĩ', b.get('thinking') == {'type': 'enabled'} and b.get('reasoning_effort') in ('low', 'high'), b)
        t.check('bỏ stream_options khi không stream', 'stream_options' not in b, b)
        r, e = chat('tcat-ds(none)')
        t.check('hậu tố (none) tắt suy nghĩ', r.status_code == 200 and e['body']['model'] == 'deepseek-v4-flash' and e['body'].get('thinking') == {'type': 'disabled'}, e['body'])
        r, e = sent('/v1/chat/completions', {'model': 'tcat-ds', 'messages': [{'role': 'user', 'content': 'a'}, {'role': 'assistant', 'content': 'b'}, {'role': 'user', 'content': 'c'}]})
        t.check('DeepSeek: điền phần suy nghĩ lượt trước', e['body']['messages'][1].get('reasoning_content') == ' ', e['body'])
        r, e = chat('deepseek-v4-pro-max')
        t.check('tên deepseek-v4-pro-max bật mức max', e['body'].get('model') == 'deepseek-v4-pro' and e['body'].get('reasoning_effort') == 'max', e['body'])
        r, e = sent('/v1/messages', {'model': 'tcat-ds', 'max_tokens': 50, 'thinking': {'type': 'disabled'}, 'messages': [{'role': 'user', 'content': 'a'}]})
        t.check('khách Anthropic: đổi định dạng và tắt suy nghĩ', r.status_code == 200 and r.json()['type'] == 'message' and e['body'].get('thinking') == {'type': 'disabled'}, r.text)

        add('groq', 'tcat-groq=qwen/qwen3-32b')
        r, e = sent('/v1/chat/completions', {'model': 'tcat-groq', 'messages': [{'role': 'assistant', 'content': 'b', 'reasoning_content': 'x'}, {'role': 'user', 'content': 'c'}]})
        t.check('Groq: bỏ trường suy nghĩ lượt trước', 'reasoning_content' not in e['body']['messages'][0], e['body'])

        add('cloudflare-ai', 'tcat-cf=@cf/zai-org/glm-5.3')
        r, e = chat('tcat-cf', messages=[{'role': 'user', 'content': [{'type': 'text', 'text': 'a'}, {'type': 'text', 'text': 'b'}]}])
        t.check('Cloudflare: nội dung là chuỗi', e['body']['messages'][0]['content'] == 'ab', e['body'])

        add('azure', 'tcat-az=gpt-5.5', base_url=MOCK + '?api-version=2024-10-01-preview')
        r, e = chat('tcat-az(high)')
        t.check('Azure: đường dẫn theo bản triển khai, khóa ở api-key', '/openai/deployments/gpt-5.5/chat/completions' in e['path'] and e['query'] == 'api-version=2024-10-01-preview' and e['headers'].get('api-key') == 'sk-tcat' and 'authorization' not in e['headers'], e)

        add('api-airforce', 'tcat-air=kimi-k2.7-code')
        r, e = chat('tcat-air')
        j = r.json()
        t.check('nhà cung cấp chỉ trả luồng: ghép thành JSON', e['body'].get('stream') is True and j.get('object') == 'chat.completion' and j['choices'][0]['message']['content'] and j['usage']['completion_tokens'] > 0, r.text)

        add('minimax', 'tcat-mm=MiniMax-M2.5', provider='anthropic_compat', base_url=MOCK)
        r, e = sent('/v1/messages', {'model': 'tcat-mm', 'max_tokens': 50, 'context_management': {'edits': []}, 'tools': [{'name': 'f', 'input_schema': {'type': 'object', 'properties': {}}}, {'type': 'web_search_20250305', 'name': 'web_search'}], 'messages': [{'role': 'user', 'content': 'a'}]})
        b = e['body']
        t.check('MiniMax: bỏ công cụ dựng sẵn, thêm type cho công cụ', [x.get('type') for x in b['tools']] == ['custom'] and 'context_management' not in b and b['tools'][0]['input_schema']['properties'] == {}, b)

        add('ollama-local', 'tcat-ol=qwen3.5', api_key='')
        r, e = chat('tcat-ol')
        t.check('Ollama Local chạy không cần khóa', r.status_code == 200 and 'authorization' not in e['headers'], r.text)
        r, e = chat('mock-gpt', stream_options={'include_usage': True}, reasoning_effort='low')
        t.check('upstream tự khai báo không bị sửa request', e['body'].get('reasoning_effort') == 'low', e['body'])
        r = t.admin_post('upstreams', {'action': 'fetch_models', 'provider': 'openai_compat', 'catalog': 'groq', 'base_url': MOCK + '/v1', 'api_key': 'x'})
        t.check('tải danh sách model', r.get('status') == 'success' and len(r.get('models', [])) > 0, r)
    finally:
        clean()
        for i in ids('models', 'deepseek-v4-pro-max'):
            t.admin_post('models', {'action': 'delete', 'id': i})
        m = re.search(r'Test catalog.*?data-id="(\d+)"', t.web.get(ADMIN + 'keys').text, re.S)
        if m:
            t.admin_post('keys', {'action': 'delete', 'id': m.group(1)})
    passed = sum(1 for _, ok in t.RESULTS if ok)
    print('\nKết quả: %d/%d đạt' % (passed, len(t.RESULTS)))
    sys.exit(0 if passed == len(t.RESULTS) else 1)


if __name__ == '__main__':
    main()
