<?php

/**
 * Kiểm tra bộ chạy plugin JavaScript bằng các trường hợp của bản Blood.
 * Chạy: php tests/aigateway/test_js.php
 */

declare(strict_types=1);

use NukeViet\Module\aigateway\Js\Keywords;
use NukeViet\Module\aigateway\Js\Override;
use NukeViet\Module\aigateway\Js\Plugin;
use NukeViet\Module\aigateway\Js\Tree;
use NukeViet\Module\aigateway\Js\Trouble;
use NukeViet\Module\aigateway\Js\Unfit;

if (PHP_SAPI !== 'cli') {
    exit('Stop!!!');
}
define('NV_MAINFILE', true);
spl_autoload_register(function (string $class) {
    require dirname(__DIR__, 2) . '/src/modules/aigateway/' . str_replace(['NukeViet\\Module\\aigateway\\', '\\'], ['', '/'], $class) . '.php';
});

$bad = $count = 0;
function same(string $name, mixed $got, mixed $want): void
{
    global $bad, $count;
    ++$count;
    if ($got !== $want) {
        ++$bad;
        echo "SAI  $name\n  nhận: " . var_export($got, true) . "\n  cần:  " . var_export($want, true) . "\n";
    }
}

function fails(string $name, callable $do): void
{
    try {
        $do();
        same($name, 'không báo lỗi', 'báo lỗi');
    } catch (Unfit) {
        same($name, true, true);
    }
}

// Thân hàm và JSON nó trả về
$cases = [
    ['return [1 + 2 * 3 ** 2, 7 % 3, -7 % 3, 1 / 4, \'5\' * \'2\', \'1\' + 2, 5 - \'2\', 2 ** -1]', '[19,1,-1,0.25,10,"12",3,0.5]'],
    ['return [null ?? 1, 0 ?? 1, 0 || 2, \'\' && 3, !\'a\', typeof null, typeof undefinedName, typeof (() => 1), void 0]', '[1,0,2,"",false,"object","undefined","function",null]'],
    ['return [\'\' == 0, null == undefined, null == 0, NaN == NaN, \'1\' == 1, \'b\' > \'a\', \'10\' < \'9\', 10 < 9]', '[true,true,false,false,true,true,true,false]'],
    ['return [5 & 3, 5 | 3, 5 ^ 3, ~5, 1 << 31, -1 >>> 0, -9 >> 1]', '[1,7,6,-6,-2147483648,4294967295,-5]'],
    ['let a = {b: [1, {c: 2}]}; return [a?.b?.[1]?.c, a?.x?.y.z, a.x?.(1), a.b.length, a[\'b\'][0]]', '[2,null,null,2,1]'],
    ['let i = 1; let j = i++ + ++i; let o = {n: 1}; o.n += 5; o.m ??= 7; o.n ||= 9; return [i, j, o]', '[3,4,{"n":6,"m":7}]'],
    ['return {b: 1, 2: \'x\', a: undefined, 1: \'y\', f() {}, d: [undefined, () => 1]}', '{"1":"y","2":"x","b":1,"d":[null,null]}'],
    ['return [0.1 + 0.2, 1e21, 123456789012345680000, 1e-7, -0, 100, 1.50, NaN]', '[0.30000000000000004,1e+21,123456789012345680000,1e-7,0,100,1.5,null]'],
    ['const {a, b: {c = 5, ...r}, ...rest} = {a: 1, b: {d: 2, e: 3}, f: 4}; const [x, , y = 9, ...z] = [1, 2, undefined, 4, 5]; return [a, c, r, rest, x, y, z]', '[1,5,{"d":2,"e":3},{"f":4},1,9,[4,5]]'],
    ['let a = 1, b = 2; [a, b] = [b, a]; return [a, b, 1 < 2 ? \'y\' : \'n\', (1, 2)]', '[2,1,"y",2]'],
    ['return `a${1 + 1}b${`c${3}`}`', '"a2bc3"'],
    ['return [\'a\' in {a: 1}, \'b\' in {a: 1}, 1 in [1], delete {}.x, [] instanceof Array, new Error(\'x\') instanceof Error]', '[true,false,false,true,true,true]'],
    ['let s = 0; for (let i = 0; i < 10; i++) { if (i === 3) continue; if (i > 6) break; s += i } return s', '18'],
    ['let f = []; for (let i = 0; i < 3; i++) f.push(() => i); return f.map(g => g())', '[0,1,2]'],
    ['let r = []; for (const k in {a: 1, b: 2}) r.push(k); for (const [k, v] of Object.entries({x: 9})) r.push(k, v); return r', '["a","b","x",9]'],
    ['try { null.x } catch (e) { return [e.message, e.name, e instanceof TypeError] } finally { }', '["Cannot read properties of null (reading \'x\')","TypeError",true]'],
    ['let r = []; try { try { throw new Error(\'a\') } finally { r.push(1) } } catch ({message}) { r.push(message) } return r', '[1,"a"]'],
    ['switch (3) { case 1: return \'one\'; case 3: case 4: return \'more\'; default: return \'none\' }', '"more"'],
    ['let n = 0; do { n++ } while (n < 5); while (true) { if (n-- < 0) break } return n', '-2'],
    ['return g(3); function g(n) { return n ? n * g(n - 1) : 1 }', '6'],
    ['function A(x) { this.x = x } return [new A(4).x, (function () { return arguments.length })(1, 2)]', '[4,2]'],
    ['const c = 1; c = 2', 'error: Assignment to constant variable.'],
    ['throw new Error(\'no luck\')', 'error: no luck'],
    ['return missing', 'error: missing is not defined'],
    ['const o = {}; o.f()', 'error: o.f is not a function'],
    ['while (true) {}', 'error: plugin call timed out'],
    ['function f() { return f() } return f()', 'error: Maximum call stack size exceeded'],
    ['let s = \'x\'; while (true) s += s', 'error: plugin memory limit exceeded'],
    ['return [3, 1, 10].sort().concat([[3, 1, 10].sort((a, b) => a - b)])', '[1,10,3,[1,3,10]]'],
    ['const a = [1, 2, 3, 4]; return [a.slice(-2), a.splice(1, 2, \'x\'), a, a.indexOf(4), a.includes(9), a.reverse().join(\'-\')]', '[[3,4],[2,3],[4,"x",1],2,false,"4-x-1"]'],
    ['return [[1, 2, 3].reduce((a, b) => a + b), [1, 2].some(x => x > 1), [].every(x => false), [5, 6].findIndex(x => x === 6), [[1], [2, [3]]].flat(), Array.from({length: 2}, (_, i) => i * 2)]', '[6,true,true,1,[1,2,[3]],[0,2]]'],
    ['return [\'Abc\'.toUpperCase(), \' x \'.trim(), \'a,b,,c\'.split(\',\'), \'abc\'.split(\'\'), \'a1b22\'.split(/\\d+/), \'abcabc\'.lastIndexOf(\'b\'), \'abc\'.at(-1), \'x\'.repeat(3), \'5\'.padStart(3, \'0\')]', '["ABC","x",["a","b","","c"],["a","b","c"],["a","b",""],4,"c","xxx","005"]'],
    ['return [\'a-b-c\'.replace(/-/g, \'+\'), \'a-b\'.replace(\'-\', \'$$\'), \'John Smith\'.replace(/(\\w+) (\\w+)/, \'$2, $1\'), \'abc\'.replace(/b/, m => m + m), \'a.b.c\'.replaceAll(\'.\', \'/\')]', '["a+b+c","a$b","Smith, John","abbc","a/b/c"]'],
    ['return [\'1280x720\'.match(/^(\\d+)x(\\d+)$/).slice(1), \'aXbX\'.match(/X/g), \'q\'.match(/z/), [...\'a1b2\'.matchAll(/[a-z](\\d)/g)].map(m => [m[1], m.index]), /B/i.test(\'abc\'), \'abc\'.search(/c/)]', '[["1280","720"],["X","X"],null,[["1",0],["2",2]],true,2]'],
    ['const s = \'视频😀x\'; return [s.length, s.slice(2, 4), s.indexOf(\'x\'), s.charCodeAt(0), s.charCodeAt(2), s.codePointAt(2), [...s].length, encodeURIComponent(\'é/ a\'), decodeURIComponent(\'%E8%A7%86\')]', '[5,"😀",4,35270,55357,128512,4,"%C3%A9%2F%20a","视"]'],
    ['const r = /a(.)/g; const t = \'abac\'; return [r.exec(t)[1], r.lastIndex, r.exec(t)[1], r.exec(t)]', '["b",2,"c",null]'],
    ['return [Object.keys({b: 1, a: 2}), Object.values(\'ab\'), Object.assign({}, {a: 1}, null, {b: 2}), Object.fromEntries([[\'k\', 1]]), Object.prototype.hasOwnProperty.call({q: 1}, \'q\'), Object.prototype.toString.call([])]', '[["b","a"],["a","b"],{"a":1,"b":2},{"k":1},true,"[object Array]"]'],
    ['return [Number(\'12.5\'), Number(\'\'), Number(\'x\'), parseInt(\'42px\'), parseFloat(\'3.5s\'), (1.005).toFixed(2), (2.5).toFixed(0), (255).toString(16), Number.isInteger(5.0), Math.round(-0.5), Math.max(), String([1, [2, 3]]), String({}), (1234.5678).toFixed(1)]', '[12.5,0,null,42,3.5,"1.00","3","ff",true,0,null,"1,2,3","[object Object]","1234.6"]'],
    ['const m = new Map([[\'a\', 1]]); m.set(\'b\', 2); const s = new Set([1, 1, 2]); return [m.get(\'b\'), m.size, [...m.keys()], s.size, [...s], s.has(3)]', '[2,2,["a","b"],2,[1,2],false]'],
    ['return [\'1\', \'2\', \'3\'].map(Number).filter(Boolean).concat([\'x\'].map(String))', '[1,2,3,"x"]'],
    ['return JSON.parse(\'{"a":[1,2.5,"x\\\\u00e9\\\\n",null,true],"b":{}}\')', '{"a":[1,2.5,"xé\\n",null,true],"b":{}}'],
    ['return JSON.stringify({a: [1, {b: 2}], c: undefined, d: []}, null, 2)', '"{\\n  \\"a\\": [\\n    1,\\n    {\\n      \\"b\\": 2\\n    }\\n  ],\\n  \\"d\\": []\\n}"'],
    ['return JSON.stringify({a: 1, b: 2}, [\'b\'])', '"{\\"b\\":2}"'],
    ['try { JSON.parse(\'{a}\') } catch (e) { return e.name + \': \' + e.message }', '"SyntaxError: Unexpected token \'a\' in JSON at position 1"'],
    ['return [utils.unixNow(), utils.base64(\'hi?>\'), utils.base64URL(\'hi?>\'), utils.base64URLDecode(\'aGk_Pg\'), utils.sha256(\'abc\'), utils.hmacSHA256(\'message\', \'key\')]', '[1700000000,"aGk/Pg==","aGk_Pg","hi?>","ba7816bf8f01cfea414140de5dae2223b00361a396177a9cb410ff61f20015ad","6e9ef29b75fffc5b7abae527d58fdadb2fe42e7219011976917343065f58ed4a"]'],
    ['return utils.jwtSignHS256({sub: \'1234567890\', name: \'John Doe\', iat: 1516239022}, \'your-256-bit-secret\')', '"eyJhbGciOiJIUzI1NiIsInR5cCI6IkpXVCJ9.eyJpYXQiOjE1MTYyMzkwMjIsIm5hbWUiOiJKb2huIERvZSIsInN1YiI6IjEyMzQ1Njc4OTAifQ.fdOPQ05ZfRhkST2-rIWgUpbqUsVhkkNVNcuG7Ki0s-8"'],
    ['const a = {x: [1]}; const b = utils.json.clone(a); b.x.push(2); return [a, b]', '[{"x":[1]},{"x":[1,2]}]'],
    ['utils.fetch({})', 'error: utils.fetch is not supported by this gateway'],
];
foreach ($cases as [$body, $want]) {
    try {
        $got = Plugin::load('export function t() { ' . $body . ' }', 1700000000)->call('t');
    } catch (Trouble $e) {
        $got = 'error: ' . $e->getMessage();
    }
    same($body, $got, $want);
}

$p = Plugin::load("const K = {a: 1}; export const meta = {key: 'x', n: K.a}; export const protocols = {v: {go(req, ctx) { return {r: req.q + ctx.n} }}}; function parse(x) { return x } export { parse as parseIt };", 0);
same('meta', $p->json('meta'), '{"key":"x","n":1}');
same('has', [$p->has('protocols.v.go'), $p->has('protocols.w.go'), $p->has('meta'), $p->has('parseIt')], [true, false, false, true]);
same('call', $p->call('protocols.v.go', '{"q":2}', '{"n":3}'), '{"r":5}');
same('undefined', $p->call('parseIt', ''), '');

$doc = Tree::read('{"a":[1,{"b":1.50}],"n":12345678901234567890,"x/y":"q\\u00e9"}');
$ops = [
    '{"op":"add","path":"/a/1","value":"new"}',
    '{"op":"replace","path":"/a/2/b","value":[]}',
    '{"op":"move","from":"/x~1y","path":"/z"}',
    '{"op":"copy","from":"/a/0","path":"/a/-"}',
    '{"op":"remove","path":"/a/0"}',
    '{"op":"test","path":"/z","value":"qé"}',
];
foreach ($ops as $op) {
    $doc->patch(Tree::read($op));
}
same('patch', $doc->write(), '{"a":["new",{"b":[]},1],"n":12345678901234567890,"z":"q\\u00e9"}');
fails('remove', fn () => $doc->patch(Tree::read('{"op":"remove","path":"/none"}')));
foreach (['{"a":}', '[1,2', '{} x'] as $t) {
    fails($t, fn () => Tree::read($t));
}

$body = '{"model":"m","temperature":0.7,"messages":[{"role":"system","content":"Hi"},{"role":"user","content":"Go  ","type":"x"}]}';
$rules = [
    ['{"temperature":1,"a.b":2}', '{"model":"m","temperature":1,"messages":[{"role":"system","content":"Hi"},{"role":"user","content":"Go  ","type":"x"}],"a.b":2}'],
    ['{"operations":[{"mode":"delete","path":"messages"},{"mode":"set","path":"thinking.type","value":"on"},{"mode":"set","path":"temperature","value":0,"keep_origin":true},{"mode":"move","from":"temperature","to":"t"}]}', '{"model":"m","thinking":{"type":"on"},"t":0.7}'],
    ['{"operations":[{"mode":"trim_space","path":"messages.-1.content"},{"mode":"regex_replace","path":"messages.*.content","from":"(?i)^(.)","to":"<$1>"},{"mode":"delete","path":"temperature","conditions":[{"path":"group","mode":"full","value":"vip"}]}]}', '{"model":"m","messages":[{"role":"system","content":"<H>i"},{"role":"user","content":"<G>o","type":"x"}]}'],
    ['{"operations":[{"mode":"prune_objects","path":"messages","value":"x"},{"mode":"append","path":"messages","value":{"role":"z"}},{"mode":"set","path":"no","value":1,"conditions":[{"path":"temperature","mode":"gt","value":0.7}]}]}', '{"model":"m","temperature":0.7,"messages":[{"role":"system","content":"Hi"},{"role":"z"}]}'],
];
foreach ($rules as [$rule, $want]) {
    same($rule, Override::run($body, $rule, '{"group":"vip"}'), '{"body":' . $want . '}');
}
same('return_error', Override::run($body, '{"operations":[{"mode":"set_header","path":"X-A","value":"1"},{"mode":"return_error","value":{"message":"no","code":"Too Bad"}}]}'), '{"reject":{"code":"param_override","message":"no"}}');
same('set_header', Override::run('{}', '{"operations":[{"mode":"set_header","path":"X-A","value":"a, b"},{"mode":"set_header","path":"x-a","value":{"a":null,"$append":"c"}}]}'), '{"body":{},"headers":{"set":{"x-a":"b,c"}}}');
fails('fly', fn () => Override::run($body, '{"operations":[{"mode":"fly"}]}'));

$l = new Keywords("Secret plan\n\n 内部 \nab\nSecret plan");
same('keywords', [count($l->words), $l->longest], [3, 11]);
same('find', $l->find('the SECRET PLAN and 内部使用', false), ['Secret plan', '内部']);
same('find exact', $l->find('the SECRET PLAN, AB ab', true), ['ab']);

echo $bad ? "$bad/$count trường hợp sai\n" : "$count trường hợp đều đạt\n";
exit($bad ? 1 : 0);
