#!/usr/bin/env python3
"""
Kiểm thử Vertex AI, model dự phòng cho ảnh và tệp, thử lại khi lỗi tạm thời, thay ảnh bằng chữ của AI Gateway.

Khóa Service Account được tạo tại chỗ, Google được thay bằng upstream giả. Chạy xong xóa upstream, model, khóa đã thêm
và trả cấu hình model dự phòng về như cũ. Tham số giống run_tests.py.
"""
import base64
import html
import json
import re
import subprocess
import sys
import time
from urllib.parse import parse_qs

import run_tests as t
from test_catalog import ADMIN, MOCK, ids

NAMES = ['deepseek-chat', 'gpt-4o', 'gemini-2.5-flash-tv', 'veo-tv', 'tvx-model', 'gemini-3-flash-preview']
IMG = 'data:image/png;base64,iVBORw0KGgo='
CAPS = ['vision', 'pdf', 'audioInput', 'videoInput']


def upstream(title, catalog, models, base, key='sk-tvx-secret', provider='openai_compat', **extra):
    return t.admin_post('upstreams', dict({'save': 1, 'catalog': catalog, 'provider': provider, 'title': 'tvx ' + title, 'base_url': MOCK + base, 'api_key': key,
                                           'models': models, 'priority': 1, 'weight': 1, 'timeout': 60, 'status': 1}, **extra))


def clean():
    for i in ids('upstreams', 'tvx '):
        t.admin_post('upstreams', {'action': 'delete', 'id': i})
    for i in ids('combos', 'tvx-combo'):
        t.admin_post('combos', {'action': 'delete', 'id': i})


def pools():
    """Cấu hình model dự phòng đang lưu, đọc lại từ biểu mẫu"""
    page = t.web.get(ADMIN + 'combos').text
    form = page[page.index('id="aigw-adapter-form"'):]
    out = {'action': 'adapter'}
    for cap in CAPS:
        out['models_' + cap] = html.unescape(re.search(r'name="models_%s"[^>]*>(.*?)</textarea>' % cap, form, re.S).group(1))
        for f in ('enabled_', 'rotate_'):
            if re.search(r'name="%s%s"[^>]*checked' % (f, cap), form):
                out[f + cap] = 1
    return out


def user(*blocks):
    return [{'role': 'user', 'content': list(blocks)}]


def main():
    if not t.web_login():
        raise SystemExit('Không đăng nhập được')
    clean()
    saved = pools()
    pem = subprocess.run(['openssl', 'genpkey', '-algorithm', 'RSA', '-pkeyopt', 'rsa_keygen_bits:2048'], capture_output=True, text=True, check=True).stdout
    sa = json.dumps({'type': 'service_account', 'project_id': 'du-an-1', 'client_email': 'a@du-an-1.iam.gserviceaccount.com', 'private_key': pem, 'token_uri': MOCK + '/token'})
    key = t.front_post('keys', {'action': 'create', 'title': 'Test vertex'}).get('key')
    have = {n: bool(ids('models', '>' + n + '<')) for n in NAMES}

    def call(path, body=None, method='POST', headers=None):
        since = time.time()
        r = t.gw(path, body, key=key, method=method, headers=headers)
        return r, t.mock_entries(since)

    def chat(model, content='x', **extra):
        return call('/v1/chat/completions', dict({'model': model, 'messages': content if isinstance(content, list) else [{'role': 'user', 'content': content}]}, **extra))

    try:
        for n in NAMES:
            if not have[n]:
                t.admin_post('models', {'action': 'save', 'model': n, 'title': n, 'kind': 'video' if n == 'veo-tv' else '', 'price_unit': 0.1 if n == 'veo-tv' else 0, 'price_input': 1, 'price_output': 1, 'is_public': 1, 'status': 1})

        print('== Vertex AI')
        t.check('khóa API thường bị từ chối', upstream('sai', 'vertex', 'x', '', key='AIzaSyabc').get('input') == 'api_key')
        r = upstream('vertex', 'vertex', 'gemini-2.5-flash-tv=gemini-2.5-flash\ngemini-3-flash-preview\nveo-tv=veo-3.1-generate-preview', '', key=sa)
        t.check('lưu khóa Service Account', r.get('status') == 'success', r)
        vid = ids('upstreams', 'tvx vertex')[0]
        r = t.admin_post('upstreams', {'action': 'test', 'id': vid})
        t.check('nút kiểm tra lấy được token', r.get('status') == 'success' and 'du-an-1' in r['mess'], r)
        r, got = chat('gemini-2.5-flash-tv', reasoning_effort='low')
        t.check('lấy token rồi mới gọi model', r.status_code == 200 and [e['path'] for e in got] == ['/token', '/v1/projects/du-an-1/locations/global/endpoints/openapi/chat/completions'], (r.text[:300], [e['path'] for e in got]))
        jwt = parse_qs(got[0]['body']['_raw'])['assertion'][0].split('.')
        claims = json.loads(base64.urlsafe_b64decode(jwt[1] + '=='))
        t.check('JWT đúng nội dung', claims['iss'].startswith('a@') and claims['aud'] == MOCK + '/token' and claims['exp'] - claims['iat'] == 3600 and claims['scope'].endswith('cloud-platform'), claims)
        t.check('tên model có google/, gửi kèm token và mức suy nghĩ', got[1]['body']['model'] == 'google/gemini-2.5-flash' and got[1]['headers']['authorization'].startswith('Bearer ya29.') and got[1]['body'].get('reasoning_effort') == 'low', got[1])
        r, got = chat('gemini-2.5-flash-tv')
        t.check('dùng lại token đã lưu', r.status_code == 200 and len(got) == 1, [e['path'] for e in got])
        r, got = chat('gemini-2.5-flash-tv', user({'type': 'image_url', 'image_url': {'url': 'gs://kho-cua-chu-site/a.png'}}))
        t.check('chặn tệp gs:// của khách', r.status_code == 400 and not got, r.text)
        tools = [{'role': 'user', 'content': 'x'}, {'role': 'assistant', 'content': None, 'tool_calls': [{'id': c, 'type': 'function', 'function': {'name': 'f', 'arguments': '{}'}} for c in ('a', 'b')]},
                 {'role': 'tool', 'tool_call_id': 'a', 'content': '1'}, {'role': 'tool', 'tool_call_id': 'b', 'content': '2'}]
        r, got = chat('gemini-3-flash-preview', tools)
        calls = got[-1]['body']['messages'][1]['tool_calls']
        t.check('Gemini 3: chỉ lượt gọi công cụ đầu có chữ ký thay thế', calls[0].get('extra_content') == {'google': {'thought_signature': 'skip_thought_signature_validator'}} and 'extra_content' not in calls[1], calls)
        tools[1]['tool_calls'][0]['extra_content'] = {'google': {'thought_signature': 'that'}}
        r, got = chat('gemini-3-flash-preview', tools)
        t.check('giữ chữ ký thật của client', got[-1]['body']['messages'][1]['tool_calls'][0]['extra_content']['google']['thought_signature'] == 'that')

        print('== Veo')
        r, got = call('/v1/videos/generations', {'model': 'veo-tv', 'prompt': 'mèo', 'seconds': 4, 'n': 2, 'aspect_ratio': '16:9', 'image': IMG})
        e = got[-1]
        t.check('tạo video', r.status_code == 200 and r.json()['status'] == 'pending' and e['path'] == '/v1/projects/du-an-1/locations/us-central1/publishers/google/models/veo-3.1-generate-preview:predictLongRunning', (r.text, e['path']))
        t.check('đổi tham số sang Vertex', e['body'] == {'instances': [{'prompt': 'mèo', 'image': {'bytesBase64Encoded': 'iVBORw0KGgo=', 'mimeType': 'image/png'}}], 'parameters': {'sampleCount': 2, 'durationSeconds': 4, 'aspectRatio': '16:9'}}, e['body'])
        row = re.search(r'<tbody>\s*(<tr.*?</tr>)', t.web.get(ADMIN + 'logs').text, re.S).group(1)
        t.check('tính tiền 8 giây', '$0.8' in row, re.sub(r'<[^>]+>|\s+', ' ', row))
        job = r.json()['id']
        r, got = call('/v1/videos/' + job, method='GET')
        t.check('hỏi kết quả', r.status_code == 200 and r.json()['status'] == 'completed' and r.json()['video']['b64_json'] == 'AAAA' and got[-1]['path'].endswith(':fetchPredictOperation'), r.text)
        t.check('không đọc được công việc lạ', call('/v1/videos/' + base64.urlsafe_b64encode(b'projects/x/locations/y/publishers/z/models/m/operations/1').decode().rstrip('='), method='GET')[0].status_code == 404)
        for name, extra in (('storage_uri', {'storage_uri': 'gs://a/b'}), ('ảnh gs://', {'image': 'gs://a/b.png'}), ('video gcsUri', {'video': {'gcsUri': 'gs://a/b.mp4'}})):
            r, got = call('/v1/videos/generations', dict({'model': 'veo-tv', 'prompt': 'x'}, **extra))
            t.check('từ chối ' + name, r.status_code == 400 and not got, r.text)
        t.check('chỉ hỗ trợ generations', call('/v1/videos/edits', {'model': 'veo-tv', 'prompt': 'x'})[0].status_code == 400)

        print('== Thay ảnh model không đọc được')
        upstream('text', '', 'deepseek-chat\ntvx-model', '/v1')
        upstream('vision', '', 'gpt-4o', '/v1')
        t.admin_post('combos', {'action': 'adapter'})
        text, image = {'type': 'text', 'text': 'mô tả'}, {'type': 'image_url', 'image_url': {'url': IMG}}
        r, got = chat('deepseek-chat', user(text, image) + [{'role': 'assistant', 'content': 'ok'}] + user(text, image))
        m = got[-1]['body']['messages']
        t.check('ảnh thành chữ', m[0]['content'][1]['text'] == '[Previous image omitted from context.]' and m[2]['content'][1]['text'] == '[image omitted: model has no vision support]', m)
        r, got = chat('gpt-4o', user(text, image))
        t.check('model đọc được ảnh thì giữ nguyên', got[-1]['body']['messages'][0]['content'][1] == image, got[-1]['body'])
        r, got = chat('tvx-model', user(text, image))
        t.check('model lạ thì giữ nguyên', got[-1]['body']['messages'][0]['content'][1] == image, got[-1]['body'])
        r, got = call('/v1/messages', {'model': 'deepseek-chat', 'max_tokens': 10, 'messages': user(text, {'type': 'image', 'source': {'type': 'base64', 'media_type': 'image/png', 'data': 'iVBORw0KGgo='}})})
        t.check('client Anthropic', r.status_code == 200 and 'image omitted' in json.dumps(got[-1]['body']), got[-1]['body'])

        print('== Model dự phòng')
        r = t.admin_post('combos', {'action': 'adapter', 'enabled_vision': 1, 'models_vision': 'deepseek-chat'})
        t.check('từ chối model không đọc được ảnh', r.get('input') == 'models_vision', r)
        t.check('bật mà không có model thì báo lỗi', t.admin_post('combos', {'action': 'adapter', 'enabled_pdf': 1}).get('input') == 'models_pdf')
        r = t.admin_post('combos', {'action': 'adapter', 'enabled_vision': 1, 'models_vision': 'gpt-4o'})
        t.check('lưu model dự phòng', r.get('status') == 'success' and pools().get('models_vision') == 'gpt-4o' and pools().get('enabled_vision') == 1, (r, pools()))
        r, got = chat('deepseek-chat', user(text, image))
        t.check('ảnh chuyển sang model dự phòng', r.status_code == 200 and [e['body']['model'] for e in got] == ['gpt-4o'] and got[0]['body']['messages'][0]['content'][1] == image, got)
        row = re.search(r'<tbody>\s*(<tr.*?</tr>)', t.web.get(ADMIN + 'logs').text, re.S).group(1)
        t.check('nhật ký ghi model đã trả lời', 'gpt-4o' in row, row)
        r, got = chat('deepseek-chat')
        t.check('chỉ có chữ thì dùng đúng model đã chọn', [e['body']['model'] for e in got] == ['deepseek-chat'])
        long = [{'role': 'system', 'content': 'S'}] + [{'role': 'user' if i % 2 == 0 else 'assistant', 'content': '%d ' % i + 'a' * 30000} for i in range(40)] + user(text, image)
        r, got = chat('deepseek-chat', long)
        m = got[-1]['body']['messages']
        t.check('hội thoại quá dài được bỏ phần giữa', r.status_code == 200 and m[0]['content'] == 'S' and m[1]['content'].startswith('0 ') and m[-1]['content'][1] == image and len(m) < 20, len(m))
        t.admin_post('combos', {'action': 'save', 'name': 'tvx-combo', 'title': 'tvx-combo', 'models': 'deepseek-chat', 'strategy': 'fallback', 'is_public': 1, 'status': 1})
        r, got = chat('tvx-combo', user(text, image))
        t.check('combo không có model đọc ảnh cũng dùng model dự phòng', [e['body']['model'] for e in got] == ['gpt-4o'], got)
        i = ids('upstreams', 'tvx vision')[0]
        t.admin_post('upstreams', {'action': 'toggle', 'id': i})
        r, got = chat('deepseek-chat', user(text, image))
        t.check('model dự phòng không chạy được thì quay về model gốc', r.status_code == 200 and got[-1]['body']['model'] == 'deepseek-chat', r.text)

        print('== Thử lại')
        clean()
        upstream('flaky', '', 'tvx-model', '/flaky/v1')
        for stream in (False, True):
            began = time.time()
            r, got = chat('tvx-model', stream=stream)
            t.check('503 rồi thành công' + (' (stream)' if stream else ''), r.status_code == 200 and len(got) == 2 and time.time() - began >= 2, (r.status_code, len(got)))
        t.check('không cho upstream nghỉ khi thử lại thành công', [c for c in re.split(r'(?=aigw-provider aigw-provider-)', t.web.get(ADMIN + 'upstreams').text) if 'tvx flaky' in c and 'fa-snowflake' not in c])
        upstream('ok', '', 'tvx-model', '/v1', priority=2)
        r, got = chat('tvx-model')
        t.check('còn upstream khác thì chuyển ngay', r.status_code == 200 and got[1]['t'] - got[0]['t'] < 1, [e['mode'] for e in got])
    finally:
        clean()
        t.admin_post('combos', saved)
        for n in NAMES:
            if not have[n]:
                for i in ids('models', '>' + n + '<'):
                    t.admin_post('models', {'action': 'delete', 'id': i})
        m = re.search(r'Test vertex.*?data-id="(\d+)"', t.web.get(ADMIN + 'keys').text, re.S)
        if m:
            t.admin_post('keys', {'action': 'delete', 'id': m.group(1)})
    passed = sum(1 for _, ok in t.RESULTS if ok)
    print('\nKết quả: %d/%d đạt' % (passed, len(t.RESULTS)))
    sys.exit(0 if passed == len(t.RESULTS) else 1)


if __name__ == '__main__':
    main()
