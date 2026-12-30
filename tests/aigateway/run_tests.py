#!/usr/bin/env python3
"""
Kiểm thử AI Gateway với upstream giả (tests/mock_upstream.py).

Cần: một site NukeViet 5 đã cài module, đã thêm các upstream giả (xem docs/aigateway/README.md, phần Kiểm thử),
một tài khoản thành viên để tạo khóa. Script không gọi nhà cung cấp thật và không thanh toán thật:
phần nạp tiền gửi một webhook SePay giả tới chính site thử nghiệm.

  python3 run_tests.py --site http://localhost --user admin --password '...' --sepay-key test-sepay-secret
"""
import argparse
import concurrent.futures as cf
import json
import re
import sys
import time

import requests

P = argparse.ArgumentParser()
P.add_argument('--site', default='http://localhost')
P.add_argument('--user', default='admin')
P.add_argument('--password', required=True)
P.add_argument('--sepay-key', default='test-sepay-secret')
P.add_argument('--mock-log', default='/tmp/mock.jsonl')
P.add_argument('--module', default='aigateway')
ARGS = P.parse_args()
SITE = ARGS.site.rstrip('/')
# Base URL mà thành viên dán vào client: https://domain/v1 (cần rule rewrite /v1 -> aigw.php)
BASE = SITE + '/v1'
GW = SITE
RESULTS = []


def check(name, cond, detail=''):
    RESULTS.append((name, bool(cond)))
    print(('  PASS ' if cond else '  FAIL ') + name + ('' if cond else '  -> ' + str(detail)[:400]))
    return cond


# ---------- phiên web: đăng nhập (dùng form admin, cũng đăng nhập luôn phía người dùng) ----------
web = requests.Session()
web.headers['User-Agent'] = 'Mozilla/5.0 aigw-test'
H = {'Referer': SITE + '/', 'Origin': SITE, 'X-Requested-With': 'XMLHttpRequest'}


def web_login():
    r = web.get(SITE + '/admin/')
    cs = re.search(r'name="checkss" value="([^"]+)"', r.text).group(1)
    r = web.post(SITE + '/admin/index.php', data={'nv_login': ARGS.user, 'nv_password': ARGS.password, 'checkss': cs}, headers=H)
    return r.json().get('status') == 'success'


def page_ctx(op):
    t = web.get(SITE + '/' + ARGS.module + '/' + (op + '/' if op else '')).text
    m = re.search(r'data-action="([^"]+)"[^>]*data-checkss="([^"]+)"', t) or re.search(r'data-checkss="([^"]+)"[^>]*data-action="([^"]+)"', t)
    if not m:
        raise SystemExit('Không tìm thấy data-action/data-checkss trên trang ' + op)
    a, c = (m.group(1), m.group(2)) if 'data-action' in m.group(0)[:15] else (m.group(2), m.group(1))
    return a.replace('&amp;', '&'), c


def front_post(op, data):
    action, cs = page_ctx(op)
    data = dict(data, checkss=cs)
    url = action if action.startswith('http') else SITE + action
    return web.post(url, data=data, headers=H).json()


def admin_post(op, data):
    t = web.get(SITE + '/admin/index.php?language=vi&nv=' + ARGS.module + '&op=' + op).text
    cs = re.search(r'data-checkss="([^"]+)"', t).group(1)
    return web.post(SITE + '/admin/index.php?language=vi&nv=' + ARGS.module + '&op=' + op, data=dict(data, checkss=cs), headers=H).json()


# ---------- API của giao diện console ----------
TOKEN = None
KEYS = []


def console(method, path, body=None):
    """Gọi API của console bằng tài khoản quản trị, trả về phần data"""
    global TOKEN
    head = {'Origin': SITE}
    if TOKEN is None:
        r = requests.post(SITE + '/console/api/user/login', json={'username': ARGS.user, 'password': ARGS.password}, headers=head, timeout=60).json()
        TOKEN = r['data']['access_token']
    r = requests.request(method, SITE + '/console' + path, json=body, headers=dict(head, Authorization='Bearer ' + TOKEN), timeout=60).json()
    if not r.get('success'):
        raise RuntimeError('%s %s: %s' % (method, path, r))
    return r.get('data')


def new_key(title):
    """Tạo khóa API qua console, trả về khóa đầy đủ. drop_keys() xóa các khóa đã tạo"""
    title += ' %d' % (time.time() * 1000)
    console('POST', '/api/token', {'name': title, 'unlimited_quota': True, 'expired_time': -1})
    row = next(x for x in console('GET', '/api/token?p=1&page_size=100')['items'] if x['name'] == title)
    KEYS.append(row)
    return 'sk-' + console('POST', '/api/token/%d/key' % row['id'])['key']


def drop_keys():
    while KEYS:
        console('DELETE', '/api/token/%d' % KEYS.pop()['id'])


def set_price(model, inp=1, out=1, read=0, write=0, kind='', unit=0):
    """Đặt giá: model chat qua console, ảnh, giọng nói, video và tìm kiếm qua trang quản trị"""
    if kind:
        r = admin_post('models', {'action': 'save', 'model': model, 'kind': kind, 'price_unit': unit, 'price_input': inp, 'price_output': out})
        if r.get('status') != 'success':
            raise RuntimeError('Không đặt được giá %s: %s' % (model, r))
    else:
        console('POST', '/api/models/price', {'model_name': model, 'input': inp, 'output': out, 'cache_read': read, 'cache_write': write})


def drop_price(*models):
    for m in models:
        console('POST', '/api/models/price', {'model_name': m, 'reset': True})


def drop_catalogue(prefix):
    for m in console('GET', '/api/models?p=1&page_size=100&keyword=' + prefix)['items']:
        if m['model_name'].startswith(prefix):
            console('DELETE', '/api/models/%d' % m['id'])


def last_log():
    """Dòng nhật ký mới nhất: model, số tiền USD, nội dung phụ"""
    row = console('GET', '/api/log?p=1&page_size=1')['items'][0]
    row['usd'] = row['quota'] / 500000
    row['more'] = json.loads(row['other'] or '{}')
    return row


# ---------- gọi gateway ----------
def gw(path, body=None, key=None, headers=None, stream=False, method='POST'):
    h = {'Content-Type': 'application/json'}
    if key:
        h['Authorization'] = 'Bearer ' + key
    h.update(headers or {})
    if method == 'GET':
        return requests.get(GW + path, headers=h, timeout=60)
    return requests.post(GW + path, data=json.dumps(body or {}), headers=h, stream=stream, timeout=60)


def sse(resp):
    """Đọc SSE, trả về list (event, data)"""
    out, ev, data = [], None, []
    for line in resp.iter_lines(decode_unicode=True):
        if line is None:
            continue
        if line == '':
            if data:
                out.append((ev, '\n'.join(data)))
            ev, data = None, []
        elif line.startswith('event:'):
            ev = line[6:].strip()
        elif line.startswith('data:'):
            data.append(line[5:].lstrip())
    if data:
        out.append((ev, '\n'.join(data)))
    return out


def mock_entries(since):
    try:
        with open(ARGS.mock_log, encoding='utf-8') as f:
            return [e for e in (json.loads(l) for l in f) if e['t'] >= since]
    except FileNotFoundError:
        return []


TEXT = 'Xin chào'
TOOLS_OA = [{'type': 'function', 'function': {'name': 'get_weather', 'description': 'Thời tiết', 'parameters': {'type': 'object', 'properties': {'city': {'type': 'string'}}, 'required': ['city']}}}]
TOOLS_AN = [{'name': 'get_weather', 'description': 'Thời tiết', 'input_schema': {'type': 'object', 'properties': {'city': {'type': 'string'}}, 'required': ['city']}}]


def openai_text(resp, stream):
    if not stream:
        j = resp.json()
        return j['choices'][0]['message'].get('content') or '', j
    txt, usage, chunks = '', None, sse(resp)
    for _, d in chunks:
        if d == '[DONE]':
            continue
        j = json.loads(d)
        if j.get('usage'):
            usage = j['usage']
        for c in j.get('choices', []):
            txt += (c.get('delta') or {}).get('content') or ''
    return txt, {'usage': usage, 'done': chunks[-1][1] == '[DONE]' if chunks else False}


def anthropic_text(resp, stream):
    if not stream:
        j = resp.json()
        return ''.join(b.get('text', '') for b in j.get('content', [])), j
    txt, names = '', []
    for ev, d in sse(resp):
        j = json.loads(d)
        names.append(j.get('type'))
        if j.get('type') == 'content_block_delta' and j['delta'].get('type') == 'text_delta':
            txt += j['delta']['text']
    return txt, {'events': names}


def responses_text(resp, stream):
    if not stream:
        j = resp.json()
        return ''.join(c.get('text', '') for o in j.get('output', []) for c in o.get('content', []) if c.get('type') == 'output_text'), j
    txt, names = '', []
    for ev, d in sse(resp):
        j = json.loads(d)
        names.append(j.get('type'))
        if j.get('type') == 'response.output_text.delta':
            txt += j['delta']
    return txt, {'events': names}


def main():
    print('== Đăng nhập và tạo khóa')
    if not check('đăng nhập web', web_login()):
        sys.exit(1)
    key = new_key('Test key')
    check('tạo khóa qua console', key.startswith('sk-') and len(key) == 51, key)
    row = KEYS[-1]
    key_id = row['id']

    print('== Xác thực')
    check('không có khóa -> 401', gw('/v1/chat/completions', {'model': 'mock-gpt', 'messages': []}).status_code == 401)
    check('khóa sai -> 401', gw('/v1/chat/completions', {'model': 'mock-gpt', 'messages': []}, key='sk-aigw-wrong').status_code == 401)
    rm = gw('/v1/models', key=key, method='GET')
    check('GET /v1/models', rm.status_code == 200 and any(m['id'] == 'mock-gpt' for m in rm.json().get('data', [])), rm.text)
    rm = gw('/v1/models', key=None, headers={'x-api-key': key, 'anthropic-version': '2023-06-01'}, method='GET')
    check('GET /v1/models dạng Anthropic (x-api-key)', rm.status_code == 200 and 'has_more' in rm.json(), rm.text)

    print('== Số dư và nạp tiền (webhook SePay giả)')
    bal0 = admin_balance()
    if bal0 > 0:
        print('  (số dư đang có %.0f, bỏ qua kiểm tra 403)' % bal0)
    else:
        r = gw('/v1/chat/completions', {'model': 'mock-gpt', 'messages': [{'role': 'user', 'content': 'hi'}]}, key=key)
        check('số dư 0 -> 403', r.status_code == 403 and 'quota' in r.text.lower(), r.text)
    t = front_post('topup', {'action': 'create', 'amount': 100000})
    check('tạo lệnh nạp', t.get('status') == 'success' and t.get('code'), t)
    code = t['code']
    hook = {'id': int(time.time()), 'gateway': 'MBBank', 'transactionDate': time.strftime('%Y-%m-%d %H:%M:%S'), 'accountNumber': '0000123456789',
            'code': None, 'content': 'CT DEN ' + code + ' FT123', 'transferType': 'in', 'transferAmount': 100000, 'accumulated': 0, 'referenceCode': 'FT' + str(int(time.time()))}
    r = requests.post(BASE + '/webhook/sepay', json=hook, headers={'Authorization': 'Apikey sai-khoa'})
    check('webhook sai khóa -> 401', r.status_code == 401, r.text)
    r = requests.post(BASE + '/webhook/sepay', json=hook, headers={'Authorization': 'Apikey ' + ARGS.sepay_key})
    check('webhook đúng -> cộng tiền', r.status_code == 200 and r.json().get('success') is True, r.text)
    r = requests.post(BASE + '/webhook/sepay', json=hook, headers={'Authorization': 'Apikey ' + ARGS.sepay_key})
    bal1 = admin_balance()
    check('webhook gửi lại không cộng hai lần', abs(bal1 - bal0 - 100000) < 0.01, (bal0, bal1, r.text))
    st = front_post('topup', {'action': 'check', 'code': code})
    check('trang nạp thấy trạng thái đã nhận', st.get('state') == 1, st)

    print('== Ma trận định dạng khách × upstream')
    # Mở lại các upstream đang tạm nghỉ từ lần chạy trước để thấy được failover
    t = web.get(SITE + '/admin/index.php?language=vi&nv=' + ARGS.module + '&op=upstreams').text
    for uid in set(re.findall(r'data-aigw-action="toggle" data-id="(\d+)"', t)):
        admin_post('upstreams', {'action': 'reset', 'id': uid})
    since = time.time()
    matrix = [
        ('openai', '/v1/chat/completions', 'mock-gpt', 'OpenAI'),
        ('openai', '/v1/chat/completions', 'mock-claude', 'Anthropic'),
        ('openai', '/v1/chat/completions', 'claude-3-haiku', 'Bedrock'),
        ('anthropic', '/v1/messages', 'mock-claude', 'Anthropic'),
        ('anthropic', '/v1/messages', 'mock-gpt', 'OpenAI'),
        ('anthropic', '/v1/messages', 'claude-3-haiku', 'Bedrock'),
        ('responses', '/v1/responses', 'mock-gpt', 'OpenAI'),
    ]
    for fmt, path, model, up in matrix:
        for stream in (False, True):
            if fmt == 'openai':
                body = {'model': model, 'messages': [{'role': 'system', 'content': 'Bạn là trợ lý'}, {'role': 'user', 'content': 'Chào bạn'}], 'stream': stream}
                if stream:
                    body['stream_options'] = {'include_usage': True}
                r = gw(path, body, key=key, stream=stream)
                ok = r.status_code == 200
                txt, info = openai_text(r, stream) if ok else (r.text, {})
                extra = (info.get('usage') is not None and info.get('done')) if stream else bool(info.get('usage', {}).get('prompt_tokens'))
            elif fmt == 'anthropic':
                body = {'model': model, 'max_tokens': 200, 'system': 'Bạn là trợ lý', 'messages': [{'role': 'user', 'content': 'Chào bạn'}], 'stream': stream}
                r = gw(path, body, key=None, headers={'x-api-key': key, 'anthropic-version': '2023-06-01'}, stream=stream)
                ok = r.status_code == 200
                txt, info = anthropic_text(r, stream) if ok else (r.text, {})
                extra = (info['events'][0] == 'message_start' and info['events'][-1] == 'message_stop') if stream else info.get('stop_reason') == 'end_turn'
            else:
                body = {'model': model, 'input': 'Chào bạn', 'instructions': 'Bạn là trợ lý', 'stream': stream}
                r = gw(path, body, key=key, stream=stream)
                ok = r.status_code == 200
                txt, info = responses_text(r, stream) if ok else (r.text, {})
                extra = ('response.completed' in info['events']) if stream else info.get('object') == 'response'
            check('%-9s -> %-9s %s' % (fmt, up, 'stream' if stream else 'thường'), ok and TEXT in txt and extra, (r.status_code, txt[:200], info if not ok else ''))

    ent = mock_entries(since)
    check('đổi tên model: claude-3-haiku -> anthropic.claude-3-haiku-... trên Bedrock', any('/model/anthropic.claude-3-haiku' in e['path'] for e in ent))
    check('Bedrock ký SigV4', any(e['path'].startswith('/model/') and e['headers'].get('authorization', '').startswith('AWS4-HMAC-SHA256') for e in ent))
    check('upstream lỗi 503 được thử rồi chuyển sang upstream khác', any(e['mode'] == 'fail503' for e in ent))
    check('lỗi đầu luồng được thử lại sang upstream khác', any(e['mode'] == 'earlyerr' and e['body'].get('stream') for e in ent))

    print('== Công cụ (tool calls) qua chuyển đổi định dạng')
    for stream in (False, True):
        body = {'model': 'mock-claude', 'messages': [{'role': 'user', 'content': 'Dùng tool xem thời tiết'}], 'tools': TOOLS_OA, 'stream': stream}
        r = gw('/v1/chat/completions', body, key=key, stream=stream)
        if not stream:
            j = r.json()
            tc = j['choices'][0]['message'].get('tool_calls') or []
            ok = r.status_code == 200 and tc and tc[0]['function']['name'] == 'get_weather' and json.loads(tc[0]['function']['arguments'])['city'] == 'Hà Nội' and j['choices'][0]['finish_reason'] == 'tool_calls'
            check('OpenAI khách -> Anthropic upstream: tool_calls', ok, j)
        else:
            args, name, fin = '', None, None
            for _, d in sse(r):
                if d == '[DONE]':
                    continue
                for c in json.loads(d).get('choices', []):
                    for t in (c.get('delta') or {}).get('tool_calls') or []:
                        name = t.get('function', {}).get('name') or name
                        args += t.get('function', {}).get('arguments') or ''
                    fin = c.get('finish_reason') or fin
            check('OpenAI khách -> Anthropic upstream: tool_calls stream', name == 'get_weather' and json.loads(args or '{}').get('city') == 'Hà Nội' and fin == 'tool_calls', (name, args, fin))
        body = {'model': 'mock-gpt', 'max_tokens': 100, 'messages': [{'role': 'user', 'content': 'Dùng tool xem thời tiết'}], 'tools': TOOLS_AN, 'stream': stream}
        r = gw('/v1/messages', body, headers={'x-api-key': key, 'anthropic-version': '2023-06-01'}, stream=stream)
        if not stream:
            j = r.json()
            tu = [b for b in j.get('content', []) if b.get('type') == 'tool_use']
            check('Anthropic khách -> OpenAI upstream: tool_use', tu and tu[0]['input'].get('city') == 'Hà Nội' and j.get('stop_reason') == 'tool_use', j)
        else:
            pj, name, stop = '', None, None
            for _, d in sse(r):
                j = json.loads(d)
                if j['type'] == 'content_block_start' and j['content_block']['type'] == 'tool_use':
                    name = j['content_block']['name']
                if j['type'] == 'content_block_delta' and j['delta']['type'] == 'input_json_delta':
                    pj += j['delta']['partial_json']
                if j['type'] == 'message_delta':
                    stop = j['delta'].get('stop_reason')
            check('Anthropic khách -> OpenAI upstream: tool_use stream', name == 'get_weather' and json.loads(pj or '{}').get('city') == 'Hà Nội' and stop == 'tool_use', (name, pj, stop))

    print('== count_tokens, model không có, model mapping')
    r = gw('/v1/messages/count_tokens', {'model': 'mock-claude', 'messages': [{'role': 'user', 'content': 'xin chào'}]}, headers={'x-api-key': key, 'anthropic-version': '2023-06-01'})
    check('count_tokens', r.status_code == 200 and r.json().get('input_tokens', 0) > 0, r.text)
    # Client Anthropic với base URL https://domain/v1 sẽ gọi /v1/v1/messages
    r = requests.post(BASE + '/v1/messages', data=json.dumps({'model': 'mock-claude', 'max_tokens': 50, 'messages': [{'role': 'user', 'content': 'xin chào'}]}),
                      headers={'Content-Type': 'application/json', 'x-api-key': key, 'anthropic-version': '2023-06-01'}, timeout=60)
    check('base URL /v1 cho client Anthropic (/v1/v1/messages)', r.status_code == 200 and r.json().get('type') == 'message', r.text)
    r = requests.get(SITE + '/aigw.php/v1/models', headers={'Authorization': 'Bearer ' + key}, timeout=30)
    check('đường dẫn dự phòng /aigw.php/v1 vẫn chạy', r.status_code == 200 and r.json().get('object') == 'list', r.text)
    r = gw('/v1/chat/completions', {'model': 'khong-co-model-nay', 'messages': [{'role': 'user', 'content': 'x'}]}, key=key)
    check('model không có trong bảng giá -> 404', r.status_code == 404, r.text)
    since = time.time()
    r = gw('/v1/chat/completions', {'model': 'gpt-4o-mini', 'messages': [{'role': 'user', 'content': 'x'}]}, key=key)
    ent = [e for e in mock_entries(since) if e['path'].endswith('/chat/completions') and e['mode'] == '']
    check('gpt-4o-mini được đổi thành mock-gpt khi gửi upstream', r.status_code == 200 and ent and ent[-1]['body'].get('model') == 'mock-gpt', (r.status_code, ent[-1]['body'].get('model') if ent else None))
    check('khóa upstream gửi đúng (Bearer sk-test-openai)', ent and ent[-1]['headers'].get('authorization') == 'Bearer sk-test-openai')
    check('khóa của khách không lộ sang upstream', all(key not in json.dumps(e) for e in mock_entries(since)))

    print('== Trừ tiền')
    b_before = admin_balance()
    r = gw('/v1/chat/completions', {'model': 'mock-claude', 'messages': [{'role': 'user', 'content': 'x'}]}, key=key)
    time.sleep(0.3)
    b_after = admin_balance()
    # mock Anthropic: 80 in, 40 out, 15 cache write, 25 cache read; giá 3/15/3.75/0.3 USD/1M; ×1.2 ×26000
    expect = (80 * 3 + 40 * 15 + 15 * 3.75 + 25 * 0.3) / 1e6 * 1.2 * 26000
    check('trừ đúng tiền theo token (≈%.2f đ)' % expect, abs((b_before - b_after) - expect) < 0.05, (b_before, b_after, b_before - b_after, expect))

    print('== Giới hạn')
    admin_post('keys', {'action': 'save', 'id': key_id, 'rpm_limit': 3, 'concurrency_limit': 0, 'daily_limit': 0, 'monthly_limit': 0})
    codes = [gw('/v1/chat/completions', {'model': 'mock-gpt', 'messages': [{'role': 'user', 'content': 'x'}]}, key=key).status_code for _ in range(5)]
    check('RPM = 3: request thứ 4 bị 429', 429 in codes, codes)
    admin_post('keys', {'action': 'save', 'id': key_id, 'rpm_limit': 0, 'concurrency_limit': 1, 'daily_limit': 0, 'monthly_limit': 0})
    with cf.ThreadPoolExecutor(3) as ex:
        futs = [ex.submit(gw, '/v1/chat/completions', {'model': 'mock-slow', 'messages': [{'role': 'user', 'content': 'x'}]}, key) for _ in range(3)]
        codes = sorted(f.result().status_code for f in futs)
    check('đồng thời = 1: 3 request song song có request bị 429', codes.count(200) >= 1 and 429 in codes, codes)
    admin_post('keys', {'action': 'save', 'id': key_id, 'rpm_limit': 0, 'concurrency_limit': 0, 'daily_limit': 0, 'monthly_limit': 0})
    console('PUT', '/api/token', dict(row, model_limits_enabled=True, model_limits='mock-gpt'))
    r = gw('/v1/chat/completions', {'model': 'mock-claude', 'messages': [{'role': 'user', 'content': 'x'}]}, key=key)
    check('model ngoài danh sách cho phép -> 403', r.status_code == 403, r.text)
    console('PUT', '/api/token', row)
    admin_post('keys', {'action': 'save', 'id': key_id, 'rpm_limit': 0, 'concurrency_limit': 0, 'daily_limit': 0.01, 'monthly_limit': 0})
    r = gw('/v1/chat/completions', {'model': 'mock-gpt', 'messages': [{'role': 'user', 'content': 'x'}]}, key=key)
    check('vượt hạn mức ngày -> 429', r.status_code == 429 and 'Daily' in r.text, r.text)
    admin_post('keys', {'action': 'save', 'id': key_id, 'rpm_limit': 0, 'concurrency_limit': 0, 'daily_limit': 0, 'monthly_limit': 0})
    console('PUT', '/api/token?status_only=true', {'id': key_id, 'status': 2})
    r = gw('/v1/chat/completions', {'model': 'mock-gpt', 'messages': [{'role': 'user', 'content': 'x'}]}, key=key)
    check('tắt khóa -> 401', r.status_code == 401, r.text)
    console('PUT', '/api/token?status_only=true', {'id': key_id, 'status': 1})
    r = gw('/v1/chat/completions', {'model': 'mock-gpt', 'messages': [{'role': 'user', 'content': 'x'}]}, key=key)
    check('bật khóa lại -> 200', r.status_code == 200, r.text)

    drop_keys()

    passed = sum(1 for _, ok in RESULTS if ok)
    print('\nKết quả: %d/%d đạt' % (passed, len(RESULTS)))
    sys.exit(0 if passed == len(RESULTS) else 1)


def admin_balance():
    t = web.get(SITE + '/' + ARGS.module + '/topup/').text
    m = re.search(r'data-balance="([-0-9.]+)"', t)
    if m:
        return float(m.group(1))
    raise SystemExit('Không đọc được số dư (thiếu data-balance trên trang nạp tiền)')


if __name__ == '__main__':
    main()
