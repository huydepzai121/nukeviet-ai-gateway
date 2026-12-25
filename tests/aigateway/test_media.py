#!/usr/bin/env python3
"""
Kiểm thử ảnh, giọng nói, video, tìm kiếm web và tra cứu model của AI Gateway.

Địa chỉ trong danh mục được thay bằng upstream giả, không gọi ra ngoài. Chạy xong xóa upstream, model và khóa đã thêm.
Tham số giống run_tests.py.
"""
import base64
import re
import sys
import time

import requests

import run_tests as t
from test_catalog import ADMIN, MOCK, ids

PNG = b'\x89PNG'
WAV = b'RIFF' + b'\0' * 4 + b'WAVEfmt ' + (16).to_bytes(4, 'little') + b'\x01\0\x01\0' + (8000).to_bytes(4, 'little') + (16000).to_bytes(4, 'little') + b'\x02\0\x10\0data' + b'\0' * 4


def upstream(catalog, models, base, provider='openai_compat', **extra):
    return t.admin_post('upstreams', dict({'save': 1, 'catalog': catalog, 'provider': provider, 'title': 'tmed ' + (catalog or provider), 'base_url': MOCK + base,
                                           'api_key': 'sk-tmed-secret', 'models': models, 'priority': 1, 'weight': 1, 'timeout': 60, 'status': 1}, **extra))


def model(name, kind, unit=0, inp=0, out=0):
    return t.admin_post('models', {'action': 'save', 'model': name, 'title': name, 'kind': kind, 'price_unit': unit, 'price_input': inp, 'price_output': out, 'is_public': 1, 'status': 1})


NAMES = ['tmed-image', 'tmed-image-token', 'tmed-tts', 'tmed-el', 'tmed-stt', 'tmed-video', 'tmed-gimg', 'tmed-chat', 'tmed-chatimg', 'tavily', 'gemini', 'tmed-bad']


def clean():
    for i in ids('upstreams', 'tmed '):
        t.admin_post('upstreams', {'action': 'delete', 'id': i})
    for i in set(sum([ids('models', '>' + n + '<') for n in NAMES], [])):
        t.admin_post('models', {'action': 'delete', 'id': i})
    for i in ids('combos', 'tmed-combo'):
        t.admin_post('combos', {'action': 'delete', 'id': i})


def main():
    if not t.web_login():
        raise SystemExit('Không đăng nhập được')
    clean()
    key = t.front_post('keys', {'action': 'create', 'title': 'Test media'}).get('key')

    def call(path, body=None, method='POST', headers=None):
        since = time.time()
        r = t.gw(path, body, key=key, method=method, headers=headers)
        got = t.mock_entries(since)
        return r, (got[-1] if got else {'body': {}, 'headers': {}, 'path': '', 'query': ''}), got

    def last():
        """Dòng nhật ký mới nhất trên trang quản trị, bỏ thẻ HTML"""
        html = t.web.get(ADMIN + 'logs').text
        row = re.search(r'<tbody>\s*(<tr.*?</tr>)', html, re.S).group(1)
        return re.sub(r'\s+', ' ', re.sub(r'<[^>]+>', ' ', row))

    try:
        upstream('', 'tmed-image=mock-image\ntmed-image-token=mock-image-token\ntmed-tts=mock-tts\ntmed-stt=mock-stt\ntmed-video=mock-video\ntmed-chat=mock-gpt\ntmed-chatimg=mock-image', '/v1')
        upstream('', 'tmed-bad=mock-image', '/fail503/v1')
        upstream('elevenlabs', 'tmed-el=eleven_v4', '/v1')
        upstream('', 'tmed-gimg=gemini-2.5-flash-image\ngemini', '/v1beta/openai', 'gemini')
        r = upstream('tavily', 'tavily', '', add_models=1)
        t.check('thêm nhà cung cấp chỉ có tìm kiếm', r.get('status') == 'success', r)
        rows = t.web.get(ADMIN + 'models').text
        t.check('giá mỗi lượt lấy theo bảng tham khảo', re.search(r'&quot;model&quot;:&quot;tavily&quot;[^>]*&quot;kind&quot;:&quot;web&quot;[^>]*&quot;price_unit&quot;:&quot;0\.0(08|1)', rows), '')
        for a in (('tmed-image', 'image', 0.04), ('tmed-image-token', 'image', 0, 5, 40), ('tmed-tts', 'tts', 0, 15), ('tmed-el', 'tts', 0.01), ('tmed-stt', 'stt', 0.006),
                  ('tmed-video', 'video', 0.05), ('tmed-gimg', 'image', 0.039), ('tmed-chat', '', 0, 1, 1), ('tmed-chatimg', '', 0, 1, 10), ('gemini', 'web', 0.01), ('tmed-bad', 'image', 0.04)):
            r = model(*a)
            if r.get('status') != 'success':
                t.check('thêm model ' + a[0], False, r)

        print('== Ảnh')
        r, e, _ = call('/v1/images/generations', {'model': 'tmed-image', 'prompt': 'con mèo', 'n': 2, 'size': '1024x1024'})
        t.check('trả ảnh theo chuẩn OpenAI', r.status_code == 200 and len(r.json()['data']) == 2 and e['body'] == {'model': 'mock-image', 'prompt': 'con mèo', 'n': 2, 'size': '1024x1024'}, (r.text[:200], e['body']))
        t.check('tính tiền theo số ảnh', '2 đơn vị' in last() and '$0.08' in last(), last())
        r, e, _ = call('/v1/images/generations?response_format=binary', {'model': 'tmed-image', 'prompt': 'a'})
        t.check('ảnh dạng nhị phân', r.headers['content-type'] == 'image/png' and r.content[:4] == PNG, r.headers)
        call('/v1/images/generations', {'model': 'tmed-image-token', 'prompt': 'a'})
        t.check('ảnh tính theo token nhà cung cấp báo', '$0.04025' in last(), last())
        r, e, _ = call('/v1/images/generations', {'model': 'tmed-gimg', 'prompt': 'a'})
        t.check('Gemini tạo ảnh', r.status_code == 200 and r.json()['data'][0]['b64_json'] and e['path'] == '/v1beta/models/gemini-2.5-flash-image:generateContent' and e['headers'].get('x-goog-api-key') == 'sk-tmed-secret', (r.text[:200], e))
        r, e, _ = call('/v1/images/generations', {'model': 'tmed-chatimg', 'prompt': 'a'})
        t.check('model bán theo token mà không có usage vẫn tính tiền', r.status_code == 200 and '1.056' in last() and '$0.0105' in last(), last())
        t.check('thiếu prompt', call('/v1/images/generations', {'model': 'tmed-image'})[0].status_code == 400)
        r, e, got = call('/v1/chat/completions', {'model': 'tmed-image', 'messages': [{'role': 'user', 'content': 'a'}]})
        t.check('không gọi được model ảnh qua chat', r.status_code == 404 and not got, r.text)
        r, e, got = call('/v1/images/generations', {'model': 'tmed-tts', 'prompt': 'a'})
        t.check('không gọi được model giọng nói qua ảnh', r.status_code == 404 and not got, r.text)

        print('== Giọng nói')
        r, e, _ = call('/v1/audio/speech', {'model': 'tmed-tts', 'input': 'Xin chào', 'voice': 'nova'})
        t.check('trả âm thanh', r.status_code == 200 and r.headers['content-type'] == 'audio/mpeg' and len(r.content) == 2003 and e['body']['voice'] == 'nova', (r.headers, e['body']))
        t.check('giọng nói tính theo số ký tự', '$0.00012' in last(), last())
        r, e, _ = call('/v1/audio/speech?response_format=json', {'model': 'tmed-tts/echo', 'input': 'a'})
        t.check('giọng ghi trong tên model, trả JSON', r.json().get('format') == 'mp3' and len(base64.b64decode(r.json()['audio'])) == 2003 and e['body']['voice'] == 'echo' and e['body']['model'] == 'mock-tts', (r.text[:100], e['body']))
        r, e, _ = call('/v1/audio/speech', {'model': 'tmed-el/v1', 'input': 'a'})
        t.check('ElevenLabs', r.status_code == 200 and e['path'] == '/v1/text-to-speech/v1' and e['headers'].get('xi-api-key') == 'sk-tmed-secret', (r.text[:100], e))
        t.check('ElevenLabs thiếu giọng', call('/v1/audio/speech', {'model': 'tmed-el', 'input': 'a'})[0].status_code == 400)
        r, e, _ = call('/v1/audio/voices?provider=elevenlabs&lang=vi', method='GET')
        t.check('danh sách giọng', r.status_code == 200 and [v['model'] for v in r.json()['data']] == ['tmed-el/v1'], r.text)
        t.check('giọng của nhà cung cấp lạ', call('/v1/audio/voices?provider=x', method='GET')[0].status_code == 400)

        def stt(data, name='a.wav', files=True):
            return requests.post(t.GW + '/v1/audio/transcriptions', data=data, files={'file': (name, WAV + b'\0' * 32000, 'audio/wav')} if files else None, headers={'Authorization': 'Bearer ' + key}, timeout=60)
        since = time.time()
        r = stt({'model': 'tmed-stt', 'language': 'vi', 'prompt': 'tên <b>riêng</b>', 'timestamp_granularities[]': ['word', 'segment']})
        raw = t.mock_entries(since)[-1]['body'].get('_raw', '').encode('latin-1').decode('utf-8', 'ignore')
        t.check('chuyển giọng nói thành văn bản', r.status_code == 200 and r.json()['text'] == 'xin chào' and 'mock-stt' in raw and 'tên <b>riêng</b>' in raw and raw.count('timestamp_granularities[]') == 2, (r.text, raw[:900]))
        t.check('tính tiền theo phút', '1.5 đơn vị' in last() and '$0.009' in last(), last())
        t.check('thiếu tệp', requests.post(t.GW + '/v1/audio/transcriptions', data={'model': 'tmed-stt'}, headers={'Authorization': 'Bearer ' + key}, timeout=60).status_code == 400)

        print('== Video')
        r, e, _ = call('/v1/videos/generations', {'model': 'tmed-video', 'prompt': 'a', 'duration': 5}, headers={'Idempotency-Key': 'k1'})
        t.check('tạo video', r.status_code == 200 and r.json()['request_id'] == 'job-1' and e['body']['model'] == 'mock-video' and e['headers'].get('idempotency-key') == 'k1', (r.text, e))
        t.check('tính tiền theo giây', '5 đơn vị' in last() and '$0.25' in last(), last())
        r, e, _ = call('/v1/videos/job-1', method='GET')
        t.check('hỏi kết quả video', r.status_code == 200 and r.json()['status'] == 'done' and e['path'] == '/v1/videos/job-1', r.text)
        t.check('video của người khác', call('/v1/videos/job-2', method='GET')[0].status_code == 404)

        print('== Tìm kiếm web')
        r, e, _ = call('/v1/search', {'provider': 'tavily', 'query': ' tin  tức ', 'max_results': 3, 'provider_options': {'baseUrl': 'http://ke-gian.example'}})
        j = r.json()
        t.check('tìm kiếm', r.status_code == 200 and j['query'] == 'tin tức' and j['results'][0]['display_url'] == 'example.com/a' and e['path'] == '/search' and e['body']['max_results'] == 3, r.text)
        t.check('tính tiền theo lượt', '1 đơn vị' in last(), last())
        r, e, _ = call('/v1/search', {'model': 'gemini', 'query': 'a'})
        t.check('tìm kiếm qua Gemini', r.status_code == 200 and r.json()['answer']['text'] == 'Trả lời' and r.json()['results'][0]['title'] == 'Một', r.text)
        r, e, _ = call('/v1/web/fetch', {'provider': 'tavily', 'url': 'https://1.1.1.1/', 'max_characters': 8})
        t.check('đọc trang web', r.status_code == 200 and r.json()['content']['text'] == 'Nội dung' and e['body']['urls'] == ['https://1.1.1.1/'], r.text)
        for url in ('http://127.0.0.1/', 'http://169.254.169.254/latest', 'http://[::1]/', 'file:///etc/passwd', 'http://localhost/'):
            r, e, got = call('/v1/web/fetch', {'provider': 'tavily', 'url': url})
            t.check('chặn địa chỉ nội bộ ' + url, r.status_code == 400 and not got, r.text)

        print('== Combo, tra cứu model')
        r = t.admin_post('combos', {'action': 'save', 'name': 'tmed-combo', 'title': 'tmed-combo', 'models': 'tmed-bad\ntmed-image', 'strategy': 'fallback', 'is_public': 1, 'status': 1})
        t.check('lưu combo ảnh', r.get('status') == 'success', r)
        r, e, got = call('/v1/images/generations', {'model': 'tmed-combo', 'prompt': 'a'})
        t.check('combo chuyển sang model sau khi lỗi', r.status_code == 200 and [x['mode'] for x in got] == ['fail503', ''] and 'combo: tmed-combo' in last(), (r.text[:200], last()))
        names = lambda path: [m['id'] for m in call(path, method='GET')[0].json()['data']]
        t.check('danh sách model ảnh', {'tmed-image', 'tmed-combo'} <= set(names('/v1/models/image')) and 'tmed-tts' not in names('/v1/models/image'))
        t.check('danh sách model web', {'tavily', 'gemini'} <= set(names('/v1/models/web')))
        t.check('danh sách mặc định chỉ có model chat', 'tmed-chat' in names('/v1/models') and 'tmed-image' not in names('/v1/models'))
        r = call('/v1/models/tmed-chat', method='GET')[0]
        t.check('tra cứu một model', r.status_code == 200 and r.json()['id'] == 'tmed-chat', r.text)
        t.check('tra cứu model không có', call('/v1/models/khong-co', method='GET')[0].status_code == 404)
        r = call('/v1/models/info?id=tavily', method='GET')[0]
        t.check('thông tin model', r.json().get('kind') == 'webSearch' and r.json().get('endpoint') == '/v1/search', r.text)
        t.check('không có khóa', t.gw('/v1/images/generations', {'model': 'tmed-image', 'prompt': 'a'}).status_code == 401)
        t.check('trang giá có mục ảnh', 'Tạo ảnh' in t.web.get(t.SITE + '/' + t.ARGS.module + '/models/').text)
    finally:
        clean()
        m = re.search(r'Test media.*?data-id="(\d+)"', t.web.get(ADMIN + 'keys').text, re.S)
        if m:
            t.admin_post('keys', {'action': 'delete', 'id': m.group(1)})
    passed = sum(1 for _, ok in t.RESULTS if ok)
    print('\nKết quả: %d/%d đạt' % (passed, len(t.RESULTS)))
    sys.exit(0 if passed == len(t.RESULTS) else 1)


if __name__ == '__main__':
    main()
