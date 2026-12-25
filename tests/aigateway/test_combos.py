#!/usr/bin/env python3
"""
Kiểm thử combo model của AI Gateway với upstream giả.

Tự tạo nhà cung cấp, giá và combo có tiền tố tcombo- qua trang quản trị, chạy xong thì xóa.
Tham số giống run_tests.py, cần chạy mock_upstream.py ở cổng 9100:

  python3 test_combos.py --site http://localhost --user admin --password '...' --mock-log /tmp/mock.jsonl
"""
import json
import re
import sys
import time

import run_tests as t

MOCK = 'http://127.0.0.1:9100'
# model: (đường dẫn sự cố, giá vào USD cho 1 triệu token)
MODELS = {
    'tcombo-a': ('', 1), 'tcombo-b': ('', 2), 'tcombo-c': ('', 4),
    'tcombo-500': ('/fail500', 1), 'tcombo-503': ('/fail503', 1), 'tcombo-429': ('/fail429', 1), 'tcombo-empty': ('/empty', 1), 'tcombo-400': ('/bad400', 1),
    'gpt-4o-tcombo': ('', 1), 'deepseek-chat-tcombo': ('', 1), 'tcombo-router': ('', 1), 'tcombo-router-hong': ('/fail503', 1)
}
ADMIN = t.SITE + '/admin/index.php?language=vi&nv=' + t.ARGS.module + '&op='
IMG = [{'role': 'user', 'content': [{'type': 'text', 'text': 'Ảnh gì đây'}, {'type': 'image_url', 'image_url': {'url': 'data:image/png;base64,iVBORw0KGgo='}}]}]
MSG = [{'role': 'user', 'content': 'Chào bạn'}]


def ids(op):
    return [int(i) for i in re.findall(r'data-aigw-action="delete" data-id="(\d+)"', t.web.get(ADMIN + op).text)]


def save_combo(name, models, strategy='fallback', judge='', **more):
    data = {'action': 'save', 'name': name, 'models': '\n'.join(models), 'strategy': strategy, 'judge_model': judge, 'is_public': 1, 'status': 1}
    return t.admin_post('combos', dict(data, **more))


def reset():
    for uid in NEW['upstreams']:
        t.admin_post('upstreams', {'action': 'reset', 'id': uid})


def call(model, messages=MSG, stream=False, **more):
    """Trả về (response, danh sách model upstream đã nhận, theo thứ tự)"""
    since = time.time()
    body = dict({'model': model, 'messages': messages, 'stream': stream}, **more)
    r = t.gw('/v1/chat/completions', body, key=KEY, stream=stream)
    r.txt = t.openai_text(r, stream)[0] if r.status_code == 200 else r.text
    return r, [e['body'].get('model') for e in t.mock_entries(since)]


def log_rows():
    return re.sub(r'<[^>]+>', ' ', t.web.get(ADMIN + 'logs').text)


def price(model, inp=100, out=30, cached=20):
    """Tiền của một câu trả lời giả: 100 token vào, 20 cache, 30 token ra. Giá ra gấp 5 giá vào"""
    p = MODELS[model][1]
    return (inp * p + out * p * 5 + cached * p * 0.1) / 1e6 * 1.2 * 26000


NEW = {'upstreams': [], 'models': [], 'combos': []}
KEY = None


def main():
    global KEY
    if not t.web_login():
        raise SystemExit('Không đăng nhập được')
    before = {op: set(ids(op)) for op in NEW}
    try:
        for m, (mode, p) in MODELS.items():
            page = t.web.get(ADMIN + 'upstreams&add=1').text
            cs = re.search(r'name="checkss" value="([^"]+)"', page).group(1)
            t.web.post(ADMIN + 'upstreams&add=1', headers=t.H, data={
                'save': 1, 'title': m, 'provider': 'openai_compat', 'base_url': MOCK + mode + '/v1', 'api_key': 'sk-test', 'models': m,
                'priority': 1, 'weight': 1, 'timeout': 60, 'status': 1, 'checkss': cs})
            t.admin_post('models', {'action': 'save', 'model': m, 'price_input': p, 'price_output': p * 5, 'price_cache_write': 0, 'price_cache_read': p * 0.1, 'is_public': 1, 'status': 1})
        NEW['upstreams'] = list(set(ids('upstreams')) - before['upstreams'])
        t.check('tạo %d nhà cung cấp thử' % len(MODELS), len(NEW['upstreams']) == len(MODELS), NEW)
        j = t.front_post('keys', {'action': 'create', 'title': 'Test combo'})
        KEY = j.get('key')
        t.check('tạo khóa', bool(KEY), j)
        run()
    finally:
        for op in NEW:
            for i in set(ids(op)) - before[op]:
                t.admin_post(op, {'action': 'delete', 'id': i})
        m = re.search(r'Test combo.*?data-id="(\d+)"', t.web.get(ADMIN + 'keys').text, re.S)
        if m:
            t.admin_post('keys', {'action': 'delete', 'id': m.group(1)})
    passed = sum(1 for _, ok in t.RESULTS if ok)
    print('\nKết quả: %d/%d đạt' % (passed, len(t.RESULTS)))
    sys.exit(0 if passed == len(t.RESULTS) else 1)


def run():
    print('== Trang quản trị combo')
    t.check('tên có khoảng trắng bị từ chối', save_combo('tcombo x', ['tcombo-a']).get('input') == 'name')
    t.check('tên trùng model bị từ chối', save_combo('tcombo-a', ['tcombo-b']).get('input') == 'name')
    t.check('model chưa có giá bị từ chối', save_combo('tcombo-x', ['khong-co-gia']).get('input') == 'models')
    t.check('combo rỗng bị từ chối', save_combo('tcombo-x', []).get('input') == 'models')
    combos = [
        ('tcombo-fb', ['tcombo-a', 'tcombo-b']), ('tcombo-fb500', ['tcombo-500', 'tcombo-b']), ('tcombo-fb503', ['tcombo-503', 'tcombo-b']), ('tcombo-only429', ['tcombo-429']), ('tcombo-fb429', ['tcombo-429', 'tcombo-b']),
        ('tcombo-fbempty', ['tcombo-empty', 'tcombo-b']), ('tcombo-fb400', ['tcombo-400', 'tcombo-b']), ('tcombo-only400', ['tcombo-503', 'tcombo-400']),
        ('tcombo-onlyempty', ['tcombo-empty']), ('tcombo-rr', ['tcombo-a', 'tcombo-b', 'tcombo-c'], 'round-robin'),
        ('tcombo-img', ['deepseek-chat-tcombo', 'gpt-4o-tcombo']), ('tcombo-nest', ['tcombo-503', 'tcombo-fbempty']),
        ('tcombo-fusion', ['tcombo-a', 'tcombo-b', 'tcombo-503'], 'fusion', 'tcombo-c'), ('tcombo-fusion1', ['tcombo-a', 'tcombo-503'], 'fusion', 'tcombo-c')
    ]
    ok = [save_combo(*c).get('status') for c in combos]
    t.check('tạo %d combo' % len(combos), ok == ['success'] * len(combos), ok)
    t.check('tên combo trùng bị từ chối', save_combo('tcombo-fb', ['tcombo-a']).get('input') == 'name')
    save_combo('tcombo-loop1', ['tcombo-a'])
    save_combo('tcombo-loop2', ['tcombo-loop1'])
    loop1 = ids('combos')[-2]
    j = save_combo('tcombo-loop1', ['tcombo-loop2'], id=loop1)
    t.check('hai combo trỏ vòng vào nhau vẫn lưu được', j.get('status') == 'success', j)
    listed = [m['id'] for m in t.gw('/v1/models', key=KEY, method='GET').json()['data']]
    t.check('/v1/models có combo', 'tcombo-fb' in listed)

    print('== Dự phòng')
    r, got = call('tcombo-fb')
    t.check('dùng model đầu tiên', r.status_code == 200 and got == ['tcombo-a'], (r.txt, got))
    for stream in (False, True):
        s = ' (stream)' if stream else ''
        reset()
        r, got = call('tcombo-fb503', stream=stream)
        t.check('503 sang model sau' + s, r.status_code == 200 and t.TEXT in r.txt and got == ['tcombo-503', 'tcombo-b'], (r.txt, got))
        r, got = call('tcombo-fb500', stream=stream)
        t.check('500 sang model sau' + s, r.status_code == 200 and got == ['tcombo-500', 'tcombo-b'], (r.txt, got))
        r, got = call('tcombo-fb500', stream=stream)
        t.check('model đang nghỉ được bỏ qua' + s, r.status_code == 200 and got == ['tcombo-b'], (r.txt, got))
        reset()
        r, got = call('tcombo-fb429', stream=stream)
        t.check('429 sang model sau' + s, r.status_code == 200 and got == ['tcombo-429', 'tcombo-b'], (r.txt, got))
        r, got = call('tcombo-fbempty', stream=stream)
        t.check('trả lời rỗng sang model sau' + s, r.status_code == 200 and t.TEXT in r.txt and got == ['tcombo-empty', 'tcombo-b'], (r.txt, got))
        r, got = call('tcombo-fb400', stream=stream)
        t.check('400 sang model sau' + s, r.status_code == 200 and t.TEXT in r.txt and got == ['tcombo-400', 'tcombo-b'], (r.txt, got))
        reset()
        r, got = call('tcombo-only400', stream=stream)
        t.check('mọi model hỏng thì trả lỗi 400 gốc' + s, r.status_code == 400 and 'unsupported parameter' in r.txt, (r.status_code, r.txt))
        r, got = call('tcombo-onlyempty', stream=stream)
        t.check('model cuối trả rỗng thì vẫn trả về' + s, r.status_code == 200 and got == ['tcombo-empty'], (r.status_code, got))

    print('== Nghỉ tăng dần khi bị 429')
    reset()
    for _ in range(3):
        r, got = call('tcombo-429')
    t.check('gọi thẳng model bị 429 trả 429', r.status_code == 429, (r.status_code, r.txt))
    r, got = call('tcombo-only429')
    wait = int(r.headers.get('Retry-After') or 0)
    t.check('429 lần thứ 3 nghỉ khoảng 8 giây, combo báo Retry-After', got == [] and 5 <= wait <= 8, (r.status_code, wait, got))
    reset()

    print('== Xoay vòng')
    order = [call('tcombo-rr')[1][0] for _ in range(6)]
    t.check('mỗi lượt một model', order == ['tcombo-a', 'tcombo-b', 'tcombo-c'] * 2, order)

    print('== Ảnh, combo lồng nhau')
    r, got = call('tcombo-img')
    t.check('không có ảnh giữ nguyên thứ tự', got == ['deepseek-chat-tcombo'], got)
    r, got = call('tcombo-img', IMG)
    t.check('có ảnh thì ưu tiên model đọc được ảnh', got == ['gpt-4o-tcombo'], got)
    reset()
    r, got = call('tcombo-nest', stream=True)
    t.check('combo trong combo', t.TEXT in r.txt and got == ['tcombo-503', 'tcombo-empty', 'tcombo-b'], (r.txt, got))
    r, got = call('tcombo-loop1')
    t.check('combo trỏ vòng trả lỗi, không treo', r.status_code == 400 and got == [], (r.status_code, r.txt, got))

    smart()
    print('== Fusion và tính tiền')
    for stream in (False, True):
        s = ' (stream)' if stream else ''
        reset()
        since, b0 = time.time(), t.admin_balance()
        r, got = call('tcombo-fusion', stream=stream)
        time.sleep(0.3)
        cost, expect = b0 - t.admin_balance(), price('tcombo-a') + price('tcombo-b') + price('tcombo-c')
        ent = t.mock_entries(since)
        t.check('hỏi cả hội đồng rồi tới giám khảo' + s, t.TEXT in r.txt and sorted(got[:3]) == ['tcombo-503', 'tcombo-a', 'tcombo-b'] and got[3:] == ['tcombo-c'], (r.txt, got))
        judge = json.dumps(ent[-1]['body'], ensure_ascii=False) if ent else ''
        t.check('giám khảo nhận 2 câu trả lời' + s, '[Source 2]' in judge and '[Source 3]' not in judge and judge.count(t.TEXT) == 2, judge)
        t.check('tính đủ tiền 3 model (%.2f)' % expect + s, abs(cost - expect) < 0.05, cost)
        reset()
        r, got = call('tcombo-fusion1', stream=stream)
        t.check('chỉ một model trả lời thì bỏ giám khảo' + s, r.status_code == 200 and sorted(got) == ['tcombo-503', 'tcombo-a', 'tcombo-a'], got)
    b0 = t.admin_balance()
    reset()
    call('tcombo-fb503')
    time.sleep(0.3)
    cost = b0 - t.admin_balance()
    t.check('dự phòng tính theo model trả lời (%.2f)' % price('tcombo-b'), abs(cost - price('tcombo-b')) < 0.05, cost)
    t.check('nhật ký ghi tên combo', 'combo: tcombo-fb503' in log_rows())
    r = t.gw('/v1/messages', {'model': 'tcombo-fbempty', 'max_tokens': 50, 'messages': MSG, 'stream': True}, headers={'x-api-key': KEY, 'anthropic-version': '2023-06-01'}, stream=True)
    txt, info = t.anthropic_text(r, True)
    t.check('khách Anthropic: chuyển model, luồng chỉ có một message_start', t.TEXT in txt and info['events'].count('message_start') == 1, (txt, info))
    r = t.gw('/v1/responses', {'model': 'tcombo-fb503', 'input': 'Chào bạn', 'stream': True}, key=KEY, stream=True)
    t.check('khách Responses gọi combo', t.TEXT in t.responses_text(r, True)[0], r.status_code)


def smart():
    print('== Smart Router')
    abc = ['tcombo-a', 'tcombo-b', 'tcombo-c']
    t.check('model định tuyến không có nhà cung cấp bị từ chối', save_combo('tcombo-sx', abc, 'smart', router_model='khong-co').get('input') == 'router_model')
    ok = [save_combo('tcombo-s-' + p, abc, 'smart', router_model='tcombo-router', smart_policy=p, smart_threshold=50).get('status') for p in ('smart', 'strict', 'per-turn', 'custom')]
    ok.append(save_combo('tcombo-s-hong', abc, 'smart', router_model='tcombo-router-hong').get('status'))
    ok.append(save_combo('tcombo-s-loi', ['tcombo-a', 'tcombo-500'], 'smart', router_model='tcombo-router').get('status'))
    t.check('tạo combo smart theo 4 cách giữ phiên', ok == ['success'] * 6, ok)

    def ask(combo, text, session=None):
        more = {'prompt_cache_key': session + str(t.time.time_ns() // 10**12)} if session else {}
        r, got = call(combo, [{'role': 'user', 'content': text}], **more)
        return [g for g in got if g != 'tcombo-router' and g != 'tcombo-router-hong'], len([g for g in got if g and g.startswith('tcombo-router')]), r

    reset()
    got, asked, _ = ask('tcombo-s-smart', 'dùng tcombo-b 0.9')
    t.check('chọn model theo câu hỏi', got == ['tcombo-b'] and asked == 1, got)
    got, _, _ = ask('tcombo-s-smart', 'dùng tcombo-b 0.7')
    t.check('không đủ chắc chắn thì theo thứ tự khai báo', got == ['tcombo-a'], got)
    got, _, _ = ask('tcombo-s-custom', 'dùng tcombo-b 0.7')
    t.check('tự đặt ngưỡng 50%', got == ['tcombo-b'], got)
    seq = [ask('tcombo-s-smart', 'dùng ' + x, 'p1')[0][0] for x in ('tcombo-b 0.9', 'tcombo-c 0.6', 'tcombo-c 0.85', 'tcombo-a 0.2')]
    t.check('giữ model trong phiên, chỉ đổi khi chắc chắn', seq == ['tcombo-b', 'tcombo-b', 'tcombo-c', 'tcombo-c'], seq)
    seq = [ask('tcombo-s-strict', 'dùng ' + x, 'p2')[:2] for x in ('tcombo-b 0.9', 'tcombo-c 0.99')]
    t.check('khóa phiên: lượt sau không hỏi lại', seq == [(['tcombo-b'], 1), (['tcombo-b'], 0)], seq)
    seq = [ask('tcombo-s-per-turn', 'dùng ' + x, 'p3')[0][0] for x in ('tcombo-b 0.9', 'tcombo-c 0.99', 'x')]
    t.check('chọn lại mỗi lượt', seq == ['tcombo-b', 'tcombo-c', 'tcombo-a'], seq)
    got, asked, r = ask('tcombo-s-hong', 'dùng tcombo-b 0.9')
    t.check('model định tuyến hỏng thì chạy theo thứ tự', r.status_code == 200 and got == ['tcombo-a'] and asked == 1, got)
    reset()
    first = ask('tcombo-s-loi', 'dùng tcombo-500 0.9', 'p4')[0]
    after = ask('tcombo-s-loi', 'x', 'p4')[0]
    t.check('model đã chọn mà lỗi thì sang model khác và gỡ khỏi phiên', first == ['tcombo-500', 'tcombo-a'] and after == ['tcombo-a'], (first, after))
    b0 = t.admin_balance()
    r = t.gw('/v1/systemone', {'model': 'tcombo-router', 'state': 'dùng x 0.5', 'questions': {'route': {'type': 'choice', 'criteria': {'x': None}}}}, key=KEY)
    time.sleep(0.3)
    t.check('/v1/systemone trả nguyên câu trả lời', r.status_code == 200 and r.json()['answers']['route']['choice'] == 'x', r.text)
    cost, expect = b0 - t.admin_balance(), price('tcombo-router', 100, 10, 0)
    t.check('/v1/systemone tính tiền (%.2f)' % expect, abs(cost - expect) < 0.05, cost)
    r = t.gw('/v1/systemone', {'model': 'tcombo-router', 'state': 'x'}, key=KEY)
    t.check('/v1/systemone thiếu questions trả 400', r.status_code == 400 and 'questions' in r.text, r.text)


if __name__ == '__main__':
    main()
