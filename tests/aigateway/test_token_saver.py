#!/usr/bin/env python3
"""
Kiểm thử phần tiết kiệm token và lời nhắc riêng của AI Gateway với upstream giả.

Dùng các model mock-gpt, mock-claude, claude-3-haiku đã khai báo như trong README. Chạy xong đưa cấu hình về trạng thái tắt.
Tham số giống run_tests.py.
"""
import json
import re
import sys
import time

import run_tests as t

ADMIN = t.SITE + '/admin/index.php?language=vi&nv=' + t.ARGS.module + '&op='
LS = 'total 9\n' + '\n'.join('-rw-r--r--  1 root root %d Jan 12 10:22 file%d.php' % (i * 999, i) for i in range(40))
PRESET = {'name': 'Mẫu <b>', 'system': 'Chỉ dùng thẻ <answer> và mảng [1, 2]', 'pairs': [{'user': 'hỏi mẫu', 'assistant': 'đáp mẫu'}]}


def save(**cfg):
    data = {'presets': json.dumps(cfg.pop('presets', []), ensure_ascii=False), 'caveman_level': '', 'ponytail_level': '', 'prompt_preset': ''}
    return t.admin_post('saver', dict(data, **cfg))


def main():
    if not t.web_login():
        raise SystemExit('Không đăng nhập được')
    key = t.front_post('keys', {'action': 'create', 'title': 'Test saver'}).get('key')

    def sent(path, body, **headers):
        since = time.time()
        r = t.gw(path, body, key=key, headers=headers)
        ok = [e['body'] for e in t.mock_entries(since)]
        return r, ok[-1] if ok else {}

    def tool(name='Bash'):
        return {'model': 'mock-claude', 'max_tokens': 50, 'messages': [
            {'role': 'user', 'content': 'xem'}, {'role': 'assistant', 'content': [{'type': 'tool_use', 'id': 'a1', 'name': name, 'input': {}}]},
            {'role': 'user', 'content': [{'type': 'tool_result', 'tool_use_id': 'a1', 'content': LS}]}]}
    chat = {'model': 'mock-gpt', 'messages': [{'role': 'system', 'content': 'Gốc'}, {'role': 'user', 'content': 'Chào'}]}
    try:
        save()
        r, b = sent('/v1/messages', tool())
        t.check('mặc định không đổi request', b['messages'][2]['content'][0]['content'] == LS and 'system' not in b, b)
        t.check('bật RTK', save(rtk_enabled=1).get('status') == 'success')
        r, b = sent('/v1/messages', tool())
        out = b['messages'][2]['content'][0]['content']
        t.check('kết quả ls được rút gọn', r.status_code == 200 and 'Summary: 40 files' in out and len(out) < len(LS) / 2, out)
        t.check('{} trong input của công cụ được giữ nguyên', b['messages'][1]['content'][0]['input'] == {}, b['messages'][1])
        r, b = sent('/v1/messages', tool('Read'))
        t.check('nội dung file không bị đụng tới', b['messages'][2]['content'][0]['content'] == LS)
        r, b = sent('/v1/messages', tool(), **{'X-Aigw-Token-Saver': 'off'})
        t.check('khách tắt bằng header', b['messages'][2]['content'][0]['content'] == LS)

        save(caveman_level='full', ponytail_level='lite')
        r, b = sent('/v1/chat/completions', chat)
        s = b['messages'][0]['content']
        t.check('nối lời nhắc vào system chuẩn OpenAI', s.startswith('Gốc\n\nRespond like terse caveman') and 'lazy senior developer' in s, s)
        r, b = sent('/v1/chat/completions', dict(chat, model='mock-claude'))
        t.check('khách OpenAI gọi Anthropic: nằm trong trường system', 'caveman' in json.dumps(b.get('system')) and all(m['role'] != 'system' for m in b['messages']), b)
        r, b = sent('/v1/chat/completions', dict(chat, model='claude-3-haiku'))
        t.check('Bedrock vẫn ký đúng sau khi đổi nội dung', r.status_code == 200 and 'caveman' in json.dumps(b.get('system')), r.text)
        r, b = sent('/v1/responses', {'model': 'mock-gpt', 'input': 'Chào', 'instructions': 'Gốc'})
        t.check('Responses: nối vào chỉ dẫn của khách', b['messages'][0]['content'].startswith('Gốc\n\nRespond'), b)

        t.check('mẫu không tên bị từ chối', save(presets=[{'name': ' '}]).get('status') == 'error')
        t.check('cặp hỏi đáp thiếu ô bị từ chối', save(presets=[{'name': 'x', 'pairs': [{'user': 'a'}]}]).get('status') == 'error')
        t.check('mẫu trùng tên bị từ chối', save(presets=[{'name': 'x'}, {'name': 'X'}]).get('status') == 'error')
        p = dict(PRESET, name='Mẫu 1')
        t.check('lưu mẫu lời nhắc', save(presets=[p], prompt_preset='Mẫu 1').get('status') == 'success')
        r, b = sent('/v1/chat/completions', chat)
        t.check('chỉ dẫn giữ nguyên thẻ và ngoặc vuông', b['messages'][0]['content'] == 'Gốc\n\n' + p['system'], b['messages'][0])
        t.check('cặp mẫu nằm trước câu hỏi', [m['content'] for m in b['messages'][1:]] == ['hỏi mẫu', 'đáp mẫu', 'Chào'], b)
        page = t.web.get(ADMIN + 'saver').text
        t.check('trang quản trị escape nội dung mẫu', '<answer>' not in page and '&lt;answer&gt;' in page)
    finally:
        save()
        m = re.search(r'Test saver.*?data-id="(\d+)"', t.web.get(ADMIN + 'keys').text, re.S)
        if m:
            t.admin_post('keys', {'action': 'delete', 'id': m.group(1)})
    passed = sum(1 for _, ok in t.RESULTS if ok)
    print('\nKết quả: %d/%d đạt' % (passed, len(t.RESULTS)))
    sys.exit(0 if passed == len(t.RESULTS) else 1)


if __name__ == '__main__':
    main()
