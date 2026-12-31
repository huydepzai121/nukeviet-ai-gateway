#!/usr/bin/env python3
"""
Kiểm thử plugin xử lý yêu cầu trên combo, model kèm mức suy nghĩ, embeddings, ảnh và giọng nói.

Tham số giống test_combos.py, cần chạy mock_upstream.py ở cổng 9100. Danh sách plugin đang bật trên site được trả lại khi xong.
"""
import json
import re
import time

import requests
import run_tests as t
import test_combos as c

HEAD = {}


def console(method, path, body=None):
    r = requests.request(method, t.SITE + '/console' + path, headers=dict(HEAD, Origin=t.SITE), json=body)
    return r.json()


def plugin(name, config):
    return {'id': '', 'name': name, 'plugin': name, 'enabled': True, 'global': True, 'groups': [], 'models': [], 'config': config}


def put(*plugins):
    got = console('PUT', '/api/request_plugin/instances', {'instances': list(plugins)})
    if not got.get('success'):
        raise SystemExit(got)


def go(path, body, stream=False):
    """Trả về (mã HTTP, câu trả lời, các request upstream đã nhận)"""
    since = time.time()
    r = t.gw(path, dict(body, stream=True) if stream else body, key=c.KEY, stream=stream)
    text = r.content.decode()
    return r.status_code, text, [e['body'] for e in t.mock_entries(since)]


def words(text):
    """Ghép các mẩu chữ mà client nhận được"""
    return ''.join(json.loads('"' + x + '"') for x in re.findall(r'"(?:content|text|delta)":\s*"((?:[^"\\]|\\.)*)"', text))


def last_log():
    time.sleep(0.3)
    row = console('GET', '/api/log/?p=1&page_size=1')['data']['items'][0]
    return row['type'], json.loads(row['other'] or '{}').get('admin_info', {}).get('request_plugins')


def ask(text, model='tcombo-fb'):
    return {'model': model, 'messages': [{'role': 'user', 'content': text}]}


def run():
    ok = [c.save_combo(*x).get('status') for x in [('tcombo-fb', ['tcombo-503', 'tcombo-b']), ('tcombo-fusion', ['tcombo-a', 'tcombo-b'], 'fusion', 'tcombo-c')]]
    t.check('tạo combo', ok == ['success'] * 2, ok)
    got = console('POST', '/api/user/login', {'username': t.ARGS.user, 'password': t.ARGS.password})
    HEAD['Authorization'] = 'Bearer ' + got['data']['access_token']
    kept = console('GET', '/api/request_plugin/instances')['data']['instances'] or []
    try:
        scenarios()
    finally:
        put(*kept)


def scenarios():
    put(plugin('request-filter', {'keywords': 'cấm nói', 'replies': True}), plugin('request-redact', {'categories': ['email'], 'replies': True}))
    for m in ('tcombo-fb', 'tcombo-fusion', 'tcombo-a(high)'):
        s, x, sent = go('/v1/chat/completions', ask('Điều này cấm nói nhé', m))
        t.check(m + ': từ cấm bị chặn trước khi gửi', s == 400 and not sent, (s, x, sent))
        kind, did = last_log()
        t.check(m + ': nhật ký ghi plugin đã chặn', kind == 5 and did, (kind, did))
        s, x, sent = go('/v1/chat/completions', ask('Gửi cho a@example.com', m))
        t.check(m + ': email bị che ở mọi upstream', s == 200 and sent and 'a@example.com' not in json.dumps(sent), (s, x, sent))
        kind, did = last_log()
        t.check(m + ': nhật ký ghi plugin đã che', kind == 2 and did, (kind, did))
    s, x, sent = go('/v1/messages', dict(ask('cấm nói'), max_tokens=50))
    t.check('Anthropic: chặn đúng định dạng lỗi', s == 400 and json.loads(x).get('type') == 'error' and not sent, (s, x))
    s, x, sent = go('/v1/embeddings', {'model': 'tcombo-a', 'input': 'thư a@example.com'})
    t.check('embeddings: che', s == 200 and sent and 'a@example.com' not in json.dumps(sent), (s, x, sent))
    for path, body in (('embeddings', {'input': 'cấm nói'}), ('images/generations', {'prompt': 'cấm nói'}), ('audio/speech', {'input': 'cấm nói', 'voice': 'alloy'})):
        s, x, sent = go('/v1/' + path, dict(body, model='tcombo-a'))
        t.check(path + ': chặn', s == 400 and 'request_rejected' in x and not sent, (s, x))

    # Upstream giả luôn trả "Xin chào từ upstream giả!"
    put(plugin('request-filter', {'keywords': 'upstream giả', 'replies': True}))
    ways = {
        'chat': ('/v1/chat/completions', ask('chào')), 'anthropic': ('/v1/messages', dict(ask('chào'), max_tokens=50)),
        'responses': ('/v1/responses', {'model': 'tcombo-fb', 'input': 'chào'}), 'fusion': ('/v1/chat/completions', ask('chào', 'tcombo-fusion')),
        'gemini': ('/v1beta/models/tcombo-fb:', {'contents': [{'role': 'user', 'parts': [{'text': 'chào'}]}]})
    }
    for way, (path, body) in ways.items():
        for stream in (False, True):
            to = path + ('streamGenerateContent?alt=sse' if stream else 'generateContent') if way == 'gemini' else path
            s, x, sent = go(to, body, stream and way != 'gemini')
            t.check(way + (' luồng' if stream else '') + ': câu trả lời có từ cấm không tới client', sent and 'upstream giả' not in words(x) and 'error' in x, (s, x[:600]))
    t.check('nhật ký ghi câu trả lời bị dừng', last_log()[1])

    put(plugin('param-override', {'override': {'operations': [{'path': 'temperature', 'mode': 'set', 'value': 0.7}]}}))
    s, x, sent = go('/v1/chat/completions', ask('chào'))
    t.check('sửa tham số tới đúng upstream', s == 200 and sent and all(b.get('temperature') == 0.7 for b in sent), (s, sent))
    put()
    s, x, sent = go('/v1/chat/completions', ask('cấm nói a@example.com'))
    t.check('bỏ hết plugin thì không đổi gì', s == 200 and 'a@example.com' in json.dumps(sent), (s, sent))


if __name__ == '__main__':
    c.run = run
    c.main()
