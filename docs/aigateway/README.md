# AI Gateway cho NukeViet 5

Module cổng API AI cho NukeViet 5 (nhánh `nukeviet5.0`). Thành viên site tạo khóa API của riêng mình rồi dùng với Claude Code, Codex CLI, OpenAI SDK, Anthropic SDK hay bất kỳ công cụ nào nói chuẩn OpenAI hoặc Anthropic. Quản trị viên khai báo các nhà cung cấp phía sau bằng khóa API chính thức, đặt giá bán theo token và nhận tiền nạp qua chuyển khoản VietQR + SePay.

Ý tưởng lấy cảm hứng từ dự án sub2api nhưng mã được viết mới hoàn toàn bằng PHP theo chuẩn module NukeViet 5. Module **không** gom tài khoản gói thuê bao (OAuth Claude/ChatGPT) để bán lại, vì việc đó trái điều khoản của các nhà cung cấp; chỉ dùng khóa API chính thức.

## Tính năng

**Cổng API** (base URL `https://domain/v1`, dùng chung cho chuẩn OpenAI và Anthropic)
- `POST /v1/messages`, `POST /v1/messages/count_tokens` theo chuẩn Anthropic.
- `POST /v1/chat/completions`, `POST /v1/responses`, `POST /v1/responses/compact`, `POST /v1/embeddings`, `GET /v1/models` theo chuẩn OpenAI.
- `POST /v1/images/generations`, `POST /v1/audio/speech`, `POST /v1/audio/transcriptions`, `POST /v1/videos/generations`, `POST /v1/search`, `POST /v1/web/fetch` (xem phần Ảnh, giọng nói, video và tìm kiếm web).
- `POST /v1/systemone` cho model ra quyết định (Jev, Clef, Drex), chuyển thẳng câu hỏi và câu trả lời.
- Hỗ trợ stream (SSE) và chuyển đổi qua lại giữa ba chuẩn Chat Completions, Responses và Anthropic Messages, kể cả tool calling: client dùng chuẩn nào cũng gọi được mọi upstream.
- Nhà cung cấp: Anthropic, OpenAI, Google Gemini (qua endpoint tương thích OpenAI), AWS Bedrock (ký SigV4 hoặc API key Bedrock, đọc luồng eventstream), và mọi base URL tương thích OpenAI hoặc Anthropic.
- Nhiều upstream, có ưu tiên và trọng số, giới hạn số luồng song song cho từng upstream.
- Tự chuyển sang upstream khác khi gặp lỗi 429/5xx/401 hoặc lỗi ngay đầu luồng, tạm nghỉ upstream lỗi trong một khoảng thời gian.
- Combo model: một tên model đại diện cho nhiều model, chạy kiểu dự phòng, xoay vòng, Fusion hoặc Smart Router (xem phần Combo model).
- Bị giới hạn tốc độ hoặc hết hạn mức thì upstream nghỉ tăng dần 2, 4, 8 giây, tối đa 5 phút.
- Danh mục 95 nhà cung cấp gọi bằng khóa API, trong đó 29 nơi chỉ có ảnh, giọng nói, video hoặc tìm kiếm, kèm danh sách model và giá tham khảo (xem phần Danh mục nhà cung cấp).
- Vertex AI bằng Service Account, kèm video Veo; model dự phòng khi model không đọc được ảnh, PDF, âm thanh, video; thử lại khi nhà cung cấp lỗi tạm thời.
- Tiết kiệm token: rút gọn kết quả công cụ, bắt model trả lời ngắn, thêm lời nhắc riêng (xem phần Tiết kiệm token).
- Sticky session: cùng một phiên hội thoại ưu tiên quay về cùng upstream để tận dụng prompt cache.
- Đổi tên model (ví dụ `claude-3-5-sonnet=anthropic.claude-3-5-sonnet-20241022-v2:0` cho Bedrock), hỗ trợ ký tự đại diện `*` và `gpt-4o*`.

**Khóa người dùng và tính phí**
- Khóa gắn với tài khoản thành viên NukeViet, tra cứu bằng dạng băm và lưu mã hóa để chủ khóa xem lại được. Khóa tạo trước 5.0.09 chỉ còn dạng băm nên không xem lại được, vẫn dùng bình thường.
- Chủ khóa đặt hạn mức, thời hạn, model và địa chỉ IP được phép, nhóm giá. Quản trị đặt thêm số request mỗi phút, số request đồng thời, chi phí theo ngày và tháng.
- Nhóm giá: mỗi nhóm có hệ số riêng, kênh riêng, nhóm `auto` thử lần lượt nhiều nhóm.
- Giữ trước tiền ước tính của phần đầu vào khi gọi, trả lời xong thì tính lại theo mức dùng thật, nên nhiều request cùng lúc không tiêu quá số dư.
- Ghi nhật ký từng request: token vào, ra, cache ghi, cache đọc, chi phí gốc (USD) và giá bán, độ trễ, upstream đã dùng.
- Bảng giá theo model (USD trên 1 triệu token hoặc mỗi lượt gọi), có sẵn giá của New API, đồng bộ được từ nguồn khác; hệ số của nhóm là phần lợi nhuận.
- Ba chế độ tính tiền:
  - `wallet` (mặc định): tiền nằm trong ví của module wallet, nạp vào và trừ ra đều qua ví. Chưa cài module wallet thì không gọi được API.
  - `none`: không tính tiền, chỉ thống kê.
- Tặng tiền dùng thử khi thành viên tạo khóa đầu tiên (tùy chọn).

**Nạp tiền**
- Tạo mã VietQR với nội dung chuyển khoản riêng cho từng lệnh nạp.
- Webhook SePay tự cộng tiền khi nhận chuyển khoản; gửi lại webhook không bị cộng hai lần.
- Quản trị viên có thể duyệt tay một lệnh nạp hoặc cộng, trừ số dư.

**Giao diện**
- Giao diện chính là console tại `/console` (xem phần Giao diện console): khóa API, kênh, model và giá, nhật ký, ví, bảng giá.
- Trang ngoài site: Nạp tiền và Tài liệu kèm hướng dẫn cấu hình Claude Code, Codex CLI, SDK và cURL. Các địa chỉ cũ (tổng quan, khóa, lượng dùng, bảng giá) chuyển sang console.
- Trang quản trị của NukeViet giữ những phần console không có: kênh theo danh mục, giá ảnh, giọng nói, video, combo, tiết kiệm token, giới hạn khóa API, số dư, nạp tiền thủ công, cấu hình.
- Song ngữ Việt, Anh.

## Cấu trúc thư mục

Repo này là mã nguồn NukeViet 5 (nhánh `nukeviet5.0`, giữ nguyên lịch sử commit) cộng thêm module AI Gateway. Các phần của module:

```
src/aigw.php                                 điểm vào API, đặt ở thư mục gốc site
src/modules/aigateway/                       mã module
src/themes/aigateway/                        theme riêng cho site (trang chủ, đăng nhập, khu tài khoản kiểu sub2api)
src/themes/default/modules/aigateway/        giao diện trang thành viên
src/themes/default/css|js/aigateway.*        CSS, JS trang thành viên
src/themes/admin_default/modules/aigateway/  giao diện trang quản trị
src/themes/admin_default/css|js/aigateway.*  CSS, JS trang quản trị
tests/aigateway/                             upstream giả và bộ kiểm thử
docs/aigateway/                              tài liệu này và ảnh chụp màn hình
```

## Cài đặt

Yêu cầu: NukeViet 5 (nhánh `nukeviet5.0`), PHP 8.1 trở lên với cURL và OpenSSL, MySQL hoặc MariaDB.

1. Cài site mới: cài NukeViet từ thư mục `src/` như bình thường, module đã nằm sẵn trong đó. Site có sẵn: chép `src/modules/aigateway`, `src/assets/aigateway`, các file `aigateway` trong `src/themes/default` và `src/themes/admin_default`, cùng `src/aigw.php` vào thư mục gốc site, giữ nguyên đường dẫn.
2. Vào **Quản trị → Mở rộng → Quản lý module**, tìm "aigateway" trong danh sách module chưa cài và bấm Cài đặt.
3. Kích hoạt theme `aigateway` (**Quản trị → Giao diện → Quản lý giao diện**). Theme đã khai báo sẵn bố cục: layout `bare` cho các trang của AI Gateway (module tự vẽ thanh bên và thanh trên), layout `auth` cho đăng nhập, đăng ký, quên mật khẩu của module Thành viên. Nếu site đã cài theme trước đó, vào **Thiết lập layout** chọn lại hai layout này. Đặt AI Gateway làm module trang chủ trong **Cấu hình site → Module trang chủ** để trang chủ là trang giới thiệu dịch vụ. Giao diện quản trị giữ nguyên.
   Chỉ trang chủ của module là công khai; bảng giá, tài liệu và khu tài khoản đều yêu cầu đăng nhập.
4. Cấu hình rewrite để base URL là `https://domain/v1`. Mọi đường dẫn `/v1/...` và `/v1beta/...` (client Gemini) được đưa về `aigw.php`.

Apache: vào **Quản trị → AI Gateway → Cấu hình**, bấm **Ghi rule vào .htaccess**. Module chèn khối sau vào `.htaccess`, nằm ngoài khối `NUKEVIET_*` nên NukeViet không ghi đè khi lưu cấu hình rewrite:

```apache
#AIGATEWAY_START (module AI Gateway: base URL https://domain/v1, giao diện https://domain/console)
<IfModule mod_rewrite.c>
  RewriteEngine On
  RewriteBase /
  RewriteRule ^((?:v1(?:beta)?|console)(?:/.*)?)$ aigw.php?_p=$1 [L,QSA]
  RewriteRule ^((?:mj(?:-fast|-relax|-turbo)?|suno|sunoapi|ali|alibaba|doubao|google|hailuo|jimeng|kling|vertex-ai|vidu|xai|ent|text-to-video|image-to-video|omni-video|api/(?:v1|v3|common))/.+)$ aigw.php?_p=$1 [L,QSA]
</IfModule>
#AIGATEWAY_END
```

Nginx (trang Cấu hình cũng hiện sẵn đoạn này):

```nginx
location ^~ /v1/ {
    rewrite ^/v1/(.*)$ /aigw.php?_p=v1/$1 last;
}
location ^~ /v1beta/ {
    rewrite ^/v1beta/(.*)$ /aigw.php?_p=v1beta/$1 last;
}
location ~ ^/console(/|$) {
    rewrite ^/(console.*)$ /aigw.php?_p=$1 last;
}
location ~ ^/(?:mj(?:-fast|-relax|-turbo)?|suno|sunoapi|ali|alibaba|doubao|google|hailuo|jimeng|kling|vertex-ai|vidu|xai|ent|text-to-video|image-to-video|omni-video|api/(?:v1|v3|common))/ {
    rewrite ^/(.*)$ /aigw.php?_p=$1 last;
}
location = /aigw.php {
    include fastcgi_params;
    fastcgi_param SCRIPT_FILENAME $document_root/aigw.php;
    fastcgi_pass unix:/run/php/php-fpm.sock;   # đổi theo máy của bạn
    fastcgi_buffering off;                     # cần cho stream SSE
    fastcgi_read_timeout 600s;
}
```

Site đã cài từ trước cần cập nhật rule để có `/v1beta`, `/console` và đường dẫn tác vụ (dòng dài bắt đầu bằng `mj`): Apache thì bấm lại **Ghi rule vào .htaccess**, Nginx thì thêm các khối tương ứng ở trên. Đường dẫn tác vụ chỉ cần khi khách gọi Midjourney, Suno, Kling, Vidu... theo cách của chính nhà cung cấp; tên nào trùng với một module của site thì bỏ tên đó khỏi rule. Chưa cập nhật thì client Gemini dùng tạm địa chỉ gốc `https://domain/v1`.

Trang Cấu hình tự gọi thử base URL và báo **Đang hoạt động** khi rule đã chạy. Chưa có rule thì đường dẫn dự phòng `https://domain/aigw.php/v1` vẫn dùng được.

Muốn dùng tên miền riêng, ví dụ `https://aigateway.local/v1`: trỏ tên miền về cùng thư mục site, thêm tên miền vào danh sách tên miền của site (Quản trị → Cấu hình → Cấu hình chung), rồi nhập `https://aigateway.local` vào ô **Tên miền gateway** của module.

Với stream, nên tắt buffering ở proxy (`proxy_buffering off`, `fastcgi_buffering off`) và nâng timeout lên vài phút.

## Giao diện console

Mở `https://domain/console` (hoặc `https://domain/aigw.php/console` khi chưa có rule). Đây là giao diện của [blood-api-gateway](https://github.com/huydepzai121/blood-api-gateway), bản viết lại của [New API](https://github.com/QuantumNous/new-api), chạy trên API viết bằng PHP trong `src/modules/aigateway/Console`.

Mục nào chưa có thì không hiện trong giao diện, danh sách ở phần **Chưa có** bên dưới. Từ 5.0.09 đã có khóa API, kênh (thử, lấy danh sách model, xem số dư, sửa theo nhãn), model và nhà cung cấp, giá và nguồn đồng bộ giá, nhật ký dùng, nhật ký thao tác, bảng giá công khai. Từ 5.0.10 có thêm quản lý người dùng, xếp hạng, sân chơi, trò chuyện, thông tin hệ thống. Từ 5.0.11 có thêm gói đăng ký, mã đổi thưởng, thưởng giới thiệu, điểm danh, cổng Epay, Stripe, Creem, Waffo và các cách đăng nhập khác. Từ 5.0.12 có thêm plugin, tác vụ video và nhạc, Midjourney, xử lý yêu cầu, triển khai io.net và thông báo. Từ 5.0.13 có thêm trang System Settings, token truy cập, tùy chọn nâng cao của kênh, tự xóa tài khoản và việc chạy nền.

Gói đăng ký, mã đổi thưởng, thưởng giới thiệu và cổng thanh toán chỉ chạy sau khi quản trị xác nhận điều khoản thanh toán (`payment_setting.compliance_confirmed`), giống bản gốc. Vài điểm cần biết:

- **Tiền**: mọi khoản cộng trừ đều ghi vào module wallet. Site chưa điền Epay thì nút thanh toán trong console là các cổng của module wallet (SePay, VietQR, VNPAY...). Site đã điền Epay thì console dùng Epay và `Price` là tiền của Epay, các cổng của wallet vẫn dùng được ở trang ví của NukeViet.
- **Đăng nhập bằng dịch vụ khác**: GitHub, Discord, LinuxDO, Telegram, WeChat, OIDC và nhà cung cấp tự thêm. Địa chỉ gọi về đăng ký với dịch vụ là `https://domain/console/oauth/<tên>` (`github`, `discord`, `linuxdo`, `telegram`, `oidc` hoặc slug tự đặt). Tài khoản mới tạo ở module users và theo quy định đăng ký ở đó, site để chế độ quản trị duyệt thì dịch vụ khác không tự mở tài khoản.
- **Passkey**: dùng chung bảng khóa với module users nên đăng ký ở console thì trang thành viên cũng thấy. Nút gỡ passkey của console gỡ mọi passkey đăng nhập, giữ lại khóa bảo mật của xác thực hai bước. Tắt passkey trong console thì bước hai không đòi passkey nữa.
- **Plugin**: tệp JavaScript trong `plugins/`, hoặc tải lên ở trang Plugins, chạy bằng bộ thông dịch viết bằng PHP nên máy chủ không cần Node. Plugin cần `utils.fetch` hoặc xử lý ảnh (kiểm duyệt nội dung, nén ảnh) cài đặt được nhưng chưa bật được.
- **Tác vụ video, nhạc, Midjourney**: tiền được giữ khi gửi và tính lại khi có kết quả, tác vụ hỏng thì hoàn. Cổng hỏi tiến độ sau mỗi yêu cầu tới `aigw.php` và trong việc chạy nền mỗi phút.
- **Việc chạy nền**: theo dõi tác vụ, thử kênh theo lịch, dò model mới, gửi thông báo và dọn dữ liệu cũ chạy bằng tiến trình tự động `aigateway_tasks.php` của NukeViet. Nên vào Quản trị, Cấu hình, Tiến trình tự động, chọn cho máy chủ tự gọi rồi đặt crontab mỗi phút gọi địa chỉ có `loadcron` ở trang đó. Không có crontab thì các việc này chỉ chạy khi có người vào site, và thực tế hai lần chạy có thể cách nhau 2 phút.
- **Token truy cập** (Security & Access): dạng `nap_...`, dùng cho script gọi API của console bằng header `Authorization: Bearer`. Mỗi token chỉ có quyền đã chọn, hiện đúng một lần, lần dùng nào cũng ghi ở nhật ký thao tác. Không dùng để gọi model.
- **Tùy chọn nâng cao của kênh**: ghi đè tham số và header, đổi mã lỗi, proxy HTTP hoặc SOCKS5, HTTP/1.1, bỏ kiểm tra chứng chỉ, lời nhắc hệ thống, chuyển nguyên yêu cầu, không tính tiền câu trả lời rỗng. Có hiệu lực cho chat, embeddings, combo, ảnh, giọng nói và tác vụ.
- **Mức suy nghĩ trong tên model**: `gpt-5-high`, `claude-...-thinking`, `deepseek-v4-...-none`, hoặc thêm `@effort:high`, `@thinking:off`, `@thinking:2048` sau tên bất kỳ. Danh sách giữ nguyên tên nhận biểu thức chính quy với tiền tố `re:`.
- **Địa chỉ IP trong nhật ký** chỉ ghi khi thành viên tự bật ở Security & Access.
- **Xử lý yêu cầu** (System Settings, Request Processing): lọc từ, che thông tin cá nhân, sửa tham số, tự chọn mức suy nghĩ. Áp dụng cho chat, embeddings, combo, ảnh và giọng nói, chưa áp dụng cho tác vụ video và Midjourney.
- **io.net**: điền khóa rồi bật trong Model Deployments.
- **Thông báo**: từng người chọn nhận qua email, webhook, Bark hoặc Gotify trong hồ sơ. Email gửi bằng cấu hình thư của site, trừ khi điền máy chủ SMTP riêng hoặc Resend trong System Settings.
- **Đổi email**: theo tùy chọn cho phép đổi email của module users. Ô đăng nhập của console nhận cả tên đăng nhập và email.

- Đăng nhập, đăng ký, quên mật khẩu, xác thực 2 bước dùng chung tài khoản và quy định của module Thành viên: độ khó mật khẩu, khóa khi nhập sai nhiều lần, captcha, cho phép đăng ký hay không, nhóm mới. Đã đăng nhập ngoài site thì vào console không cần đăng nhập lại.
- Quyền: quản trị tối cao và điều hành chung là Siêu quản trị viên, quản trị của module này là Quản trị viên, còn lại là thành viên. Đăng nhập quản trị ngay ở console vẫn qua danh sách IP, tường lửa và xác thực 2 bước của trang quản trị.
- Trang Users quản lý chính tài khoản của module Thành viên. Lên quyền Quản trị viên là thêm người đó làm quản trị module này trong phần quản trị của NukeViet, hạ quyền thì bỏ ra. Tạo, đổi tên, đổi mật khẩu, khóa và xóa tài khoản theo đúng quyền của từng cấp quản trị trong cấu hình module Thành viên, quản trị chỉ của module này không làm được các việc đó. Đổi số dư ở đây ghi một giao dịch vào ví.
- Sân chơi gọi model bằng phiên đăng nhập, không cần khóa API, tính tiền như gọi bằng khóa. Trang xếp hạng cập nhật 5 phút một lần, tắt hoặc bắt đăng nhập bằng `nav.rankings` và `nav.rankings.login`.
- Trang System Info hiện mỗi máy đang chạy site. Tên máy lấy từ biến môi trường `NODE_NAME`, không có thì lấy tên máy.
- Site dùng đăng nhập qua diễn đàn hoặc SSO, hay có trường đăng ký bắt buộc riêng, thì console chuyển sang trang của module Thành viên.
- Số tiền quy đổi theo tỷ giá USD trong **Cấu hình**, 1 USD là 500.000 đơn vị.

### Chưa có

Phần lớn các mục này blood-api-gateway cũng chưa có. Nút của chúng đã được ẩn, trừ chỗ ghi rõ.

- Plugin chuyển tiếp chat, giao thức `openai_image` và `openai_responses`, `utils.fetch`, giá theo công thức. Kiểm duyệt nội dung và nén ảnh cài đặt được nhưng chưa bật được.
- Xử lý yêu cầu cho tác vụ video và Midjourney, đọc tệp nằm trong yêu cầu, trình sửa trực quan cho luật ghi đè.
- Giá theo bậc và công thức, đồng bộ giá ảnh và âm thanh. Giá ảnh, giọng nói, video đặt ở trang quản trị NukeViet.
- Quy tắc giữ phiên tự đặt: hiện theo hai quy tắc chuẩn cho Codex và Claude Code.
- Quản lý tệp log trong System Info, thứ tự của Model Square, nhóm điền sẵn, Responses qua WebSocket, `@temperature:` và `@topp:` trong tên model.
- Thử kênh bằng ảnh, rerank hoặc compact.
- Passkey không kiểm tra chứng thực của thiết bị.

Mã nguồn giao diện nằm ở `tools/aigateway-console`, dựng lại bằng `tools/aigateway-console/build.sh` (cần [Blood](https://github.com/anomalyco/blood) 0.0.23), kết quả ghi vào `src/assets/aigateway/console`.

Giấy phép: phần này theo AGPL-3.0 và điều khoản bổ sung của New API, xem `tools/aigateway-console/LICENSE`. Giữ nguyên dòng ghi công và liên kết tới dự án gốc ở chân trang.

## Cập nhật phiên bản

Sau mỗi lần kéo code mới (`git pull`, build lại Docker hoặc chép file đè), vào **Quản trị → Công cụ web → Dọn dẹp hệ thống → Làm sạch cache** (hoặc xóa tay các file trong `data/cache`). NukeViet biên dịch template Smarty và không tự kiểm tra file đã đổi, nên nếu bỏ qua bước này trang vẫn dùng template cũ (ví dụ nút hiện `dep_pick` thay vì nhãn, ô chọn thành viên không bấm được). Thao tác này cũng tăng mã phiên bản `?t=` của file JS/CSS, nên trình duyệt (cache tĩnh 30 ngày) tải lại bản mới thay vì dùng `aigateway.js` cũ. Nếu vừa cập nhật mà vẫn thấy giao diện cũ, bấm Ctrl+F5.

Một số phiên bản có thay đổi bảng dữ liệu. Module không tự chạy file SQL. Hãy sao lưu CSDL và đóng site trước, rồi làm theo thứ tự ghi ở từng dòng, không ghi gì thì chạy SQL trước khi chép mã:

| Lên phiên bản | File SQL | Nội dung |
|---|---|---|
| 5.0.01 | `docs/aigateway/upgrade-5.0.01.sql` | Bảng combo, cột mức nghỉ của upstream, cột combo trong nhật ký, cấu hình số lượt xoay vòng |
| 5.0.02 | `docs/aigateway/upgrade-5.0.02.sql` | Cột Smart Router của combo, bảng phiên hội thoại của combo |
| 5.0.03 | `docs/aigateway/upgrade-5.0.03.sql` | Cấu hình tiết kiệm token và lời nhắc riêng |
| 5.0.04 | `docs/aigateway/upgrade-5.0.04.sql` | Danh mục nhà cung cấp |
| 5.0.05 | `docs/aigateway/upgrade-5.0.05.sql` | Loại model và giá mỗi đơn vị trong bảng giá, cột số đơn vị trong nhật ký |
| 5.0.06 | `docs/aigateway/upgrade-5.0.06.sql` | Cột token Google Cloud của upstream, cấu hình thử lại và model dự phòng |
| 5.0.07 | `docs/aigateway/upgrade-5.0.07.sql` | Bảng cài đặt, thành viên, phiên và mã dùng một lần của console |
| 5.0.08 | `docs/aigateway/upgrade-5.0.08.sql` | Chuyển số dư cũ sang ví của module wallet. Phải chép mã mới và cài module wallet trước rồi mới chạy |
| 5.0.09 | `docs/aigateway/upgrade-5.0.09.sql` | Bảng kênh, khóa, giá, nhật ký theo New API và chuyển dữ liệu cũ sang. Chép mã mới rồi chạy ngay |
| 5.0.10 | `docs/aigateway/upgrade-5.0.10.sql` | Bảng máy chủ của trang System Info, bỏ hai cột mã truy cập của phiên console. Chép mã mới rồi chạy ngay |
| 5.0.11 | `docs/aigateway/upgrade-5.0.11.sql` | Gói đăng ký, mã đổi thưởng, điểm danh, đơn hàng, liên kết tài khoản, passkey. Chép mã mới rồi chạy ngay |
| 5.0.12 | `docs/aigateway/upgrade-5.0.12.sql` | Tác vụ, Midjourney, plugin, số lần gửi thông báo. Chép mã mới, chạy ngay, rồi cập nhật rule rewrite |
| 5.0.13 | `docs/aigateway/upgrade-5.0.13.sql` | Token truy cập, tùy chọn nâng cao của kênh, việc chạy nền. Chép mã mới rồi chạy ngay, sau đó đặt crontab |
| 5.0.14 | `docs/aigateway/upgrade-5.0.14.sql` | Đổi tên phương thức nạp mặc định từ tiếng Trung sang tên dễ đọc. Tên site đã tự đặt thì giữ nguyên |

Khi lên 5.0.09, hệ số giá bán cũ được nhân sẵn vào giá của từng model và số ưu tiên của nhà cung cấp được đảo lại (số lớn chạy trước). Các bảng cũ `_upstreams`, `_keys`, `_models`, `_logs` được giữ nguyên để đối chiếu, xóa tay khi không cần nữa.

Trong file, đổi `nv5_aigateway` nếu site dùng tiền tố bảng hoặc tên module khác.

## Cấu hình

1. **Cấu hình**: chọn chế độ tính tiền, đơn vị tiền và tỷ giá USD, nhóm thành viên được dùng, thời gian tạm nghỉ kênh lỗi.
2. **Kênh**: thêm trong trang Channels của console, hoặc trong **Kênh theo danh mục** ở trang quản trị để có sẵn địa chỉ và danh sách model. Khóa API được mã hóa trước khi lưu. Số ưu tiên lớn được dùng trước.
3. **Giá**: model chat và embeddings đặt giá trong trang Models của console. Ảnh, giọng nói, video và tìm kiếm đặt trong **Giá ảnh, giọng nói, video** ở trang quản trị. Model chưa có giá sẽ bị từ chối, trừ khi bật `SelfUseModeEnabled`.
4. **Nạp tiền** bằng mã chuyển khoản ở trang nạp tiền của module, không bắt buộc: nhập ngân hàng, số tài khoản, tên chủ tài khoản, số tiền tối thiểu, tối đa. Trên SePay, tạo webhook trỏ tới:

   ```
   https://domain/v1/webhook/sepay
   ```

   Kiểu xác thực "API Key", rồi dán cùng khóa đó vào ô "SePay API key" trong trang Cấu hình. SePay gửi header `Authorization: Apikey <khóa>`; module so khớp nội dung chuyển khoản (tiền tố mặc định `AIGW`) và số tiền.
5. **Module wallet** đi kèm trong bản này (`src/modules/wallet`, chỉnh từ bản 4.6 của VINADES cho NukeViet 5):
   - Cài trong Quản lý module trước khi dùng cổng API. Cài lại module wallet sẽ tạo lại bảng và mất hết số dư.
   - Bật và nhập khóa các cổng trong Quản trị, Wallet, Cổng thanh toán. Cổng nào bật thì hiện ở trang Ví của console.
   - SePay: webhook trỏ tới `https://domain/sepay-webhooks.php`, chứng thực bằng API Key.
   - VNPay: địa chỉ IPN là `https://domain/index.php?language=vi&nv=wallet&op=ipn&payment=vnpay`.
   - Phí gọi API dồn lại, đủ ngưỡng đặt trong Cấu hình thì ghi một giao dịch trừ vào ví. Trừ phần VND trước, thiếu thì trừ tiếp phần USD theo tỉ giá trong Cấu hình.
   - Giá bán một đô la số dư ở trang Ví của console là mục `Price`, tính bằng VND.

## Danh mục nhà cung cấp

Mở **Kênh theo danh mục** trong trang quản trị, bấm **Thêm nhà cung cấp** rồi chọn trong **Chọn từ danh mục** (DeepSeek, Groq, OpenRouter, Mistral, GLM, MiniMax, Azure, Ollama...) rồi dán khóa API. Địa chỉ và danh sách model được điền sẵn, nút **Tải danh sách model** lấy danh sách mới nhất từ nhà cung cấp.

- Chọn **Thêm giá cho model mới khi lưu** để có giá tham khảo. Hãy kiểm tra lại giá trước khi bán. Model chưa rõ giá thì khách chưa gọi được cho tới khi đặt giá.
- Kênh thêm ở đây cũng hiện trong trang Channels của console và sửa được ở cả hai nơi.
- Nhà cung cấp có cả hai chuẩn OpenAI và Anthropic thì gateway tự gọi địa chỉ trùng chuẩn của client, miễn là Base URL giữ nguyên như danh mục.
- Mức suy nghĩ của client (`reasoning_effort`, `thinking`) được đổi sang cách ghi mà từng model hiểu. Có thể ghi ngay trong tên model: `glm-5.3(high)`, `deepseek-v4-pro(none)`, `qwen3.7-plus(8192)`.
- Cloudflare và Azure cần thay phần trong dấu `{ }` của Base URL bằng thông tin tài khoản. Tên model của Azure là tên bản triển khai.
- Một số gói dạng Coding Plan chỉ cho dùng cá nhân. Hãy đọc điều khoản của nhà cung cấp trước khi bán lại.

Không có trong danh mục: các gói đăng nhập OAuth, cookie web và các nhà cung cấp chỉ nhận request từ ứng dụng riêng của họ (Kimi Coding, Kimchi, CodeBuddy, Qoder, Cline, Command Code).

## Combo model

Vào **AI Gateway → Combo model** để gom nhiều model dưới một tên. Khách đặt tên combo vào ô model như một model bình thường. Cách chạy theo 9Router v0.6.5:

- **Dự phòng**: thử từ trên xuống, model lỗi thì sang model sau.
- **Xoay vòng**: mỗi request bắt đầu từ model kế tiếp, model lỗi vẫn được dự phòng bằng các model còn lại. Số lượt giữ ở mỗi model đặt trong Cấu hình.
- **Fusion**: hỏi mọi model cùng lúc (không stream, không công cụ), rồi model giám khảo đọc các câu trả lời và viết câu cuối cho khách. Đủ 2 câu trả lời thì chỉ chờ thêm model chậm tối đa 8 giây. Chỉ một model trả lời được thì model đó trả lời luôn, không cần giám khảo.
- **Smart Router**: hỏi một model định tuyến (loại System One) xem câu hỏi này hợp với model nào trong combo, rồi gọi model đó trước. Model định tuyến lỗi hoặc quá 8 giây thì chạy theo thứ tự khai báo.

Cách Smart Router giữ model trong một phiên hội thoại (để tận dụng prompt cache, phiên hết hạn sau 2 giờ không dùng):

| Cách | Hoạt động |
|---|---|
| Đổi khi chắc chắn từ 80% | Mỗi lượt hỏi lại, chỉ đổi model khi model định tuyến chắc chắn từ 80% |
| Khóa một model cho cả phiên | Chỉ hỏi ở lượt đầu, sau đó giữ nguyên |
| Chọn lại ở mỗi lượt | Không giữ model |
| Tự đặt ngưỡng | Như cách đầu với ngưỡng tự nhập |

Model định tuyến phải có trong ô "Model phục vụ" của một nhà cung cấp chuẩn OpenAI có endpoint `/systemone`, ví dụ OpenRouter (`https://openrouter.ai/api/v1`, model `typesafe/jev-1.13`), Ollama (`https://ollama.com/v1`, model `clef`) hoặc Cloudflare Workers AI (`https://api.cloudflare.com/client/v4/accounts/<account_id>/ai/v1`, model `@cf/cloudflare/clef`). Lượt hỏi model định tuyến không tính tiền khách, quản trị viên chịu phí. 9Router mặc định dùng lane miễn phí của OpenCode bằng cách tự nhận là ứng dụng OpenCode; module không làm vậy nên bạn cần tự chọn model định tuyến.

Quy tắc chung:

- Combo có thể chứa combo khác. Combo trỏ vòng vào nhau thì phần bị lặp được bỏ qua.
- Request có ảnh, PDF, âm thanh hoặc video ở lượt hỏi cuối: model đọc được loại đó được đưa lên trước.
- Model trả 200 nhưng không có nội dung, hoặc từ chối riêng request đó (lỗi 400), cũng chuyển sang model sau. Với stream, gateway giữ phần đầu luồng tới khi có nội dung để còn đổi model được.
- Model có mọi upstream đang nghỉ thì được bỏ qua ngay.
- Tiền tính theo giá của model thật sự trả lời. Fusion cộng tiền của mọi model đã trả lời và giám khảo.
- Danh sách model được phép của khóa xét theo tên combo khách gọi, không xét từng model bên trong.

## Model dự phòng cho ảnh và tệp

Trang **Combo** có mục "Model dự phòng cho ảnh và tệp", chia theo ảnh, PDF, âm thanh, video và mặc định đều tắt. Khi lượt hỏi cuối có loại dữ liệu mà model khách chọn (hoặc mọi model trong combo) không đọc được, gateway thử các model trong danh sách trước, model gốc sau cùng. Lượt chỉ có chữ vẫn chạy model gốc.

- Khóa API phải được phép dùng model dự phòng. Khách trả tiền theo giá của model đã trả lời, nhật ký cũng ghi model đó.
- Hội thoại dài quá 80% ngữ cảnh của model dự phòng được bỏ bớt phần giữa, giữ lời nhắc hệ thống, vài tin đầu và lượt hỏi cuối.
- 9Router bật sẵn mục ảnh và âm thanh bằng một model miễn phí. Module này không có model miễn phí nên quản trị viên tự chọn.

Khi không có model dự phòng, ảnh, âm thanh và tệp mà model không đọc được được thay bằng một dòng chữ như `[image omitted: model has no vision support]` để nhà cung cấp không từ chối cả request. Model không có trong bảng khả năng thì giữ nguyên (9Router cũng thay với model lạ).

## Thử lại khi lỗi tạm thời

Upstream lỗi thì gateway chuyển sang upstream khác như trước. Khi không còn upstream nào sẵn sàng, gateway thử lại chính upstream đó theo quy định của 9Router: 502 và mất kết nối 3 lần cách nhau 3 giây, 503 ba lần cách nhau 2 giây, 504 hai lần cách nhau 3 giây. Riêng Vercel AI Gateway thử lại thêm khi gặp 429.

Trong combo thì chuyển thẳng sang model kế tiếp. Không thử lại khi client đã nhận dữ liệu hoặc khi hết thời gian chờ. Mỗi request thử lại giữ một tiến trình PHP thêm tối đa khoảng 9 giây, site ít tiến trình có thể tắt ở trang **Cấu hình**.

## Vertex AI

Chọn **Vertex AI** (Gemini và video Veo) hoặc **Vertex Partner** (DeepSeek, Qwen, GLM trên Google Cloud) trong danh mục nhà cung cấp.

1. Trong Google Cloud, bật Vertex AI API, tạo Service Account có quyền Vertex AI User rồi tải khóa JSON.
2. Dán nguyên nội dung tệp JSON vào ô khóa API. Tệp ADC của `gcloud` cũng dùng được khi có `quota_project_id`. Khóa API thường không dùng được.
3. Bấm nút kiểm tra: gateway xin thử token của Google, chưa gọi model.

Vùng mặc định là `global` cho chat và `us-central1` cho Veo. Muốn đổi thì sửa Base URL, ví dụ `https://europe-west4-aiplatform.googleapis.com`. Token được mã hóa, lưu trong CSDL và lấy lại trước khi hết hạn 5 phút.

Veo dùng `POST /v1/videos/generations` và `GET /v1/videos/{id}` như các model video khác, nhận `prompt`, `image`, `video` (data URL), `n`, `duration`, `aspect_ratio`, `resolution`, `seed`, `negative_prompt`, `generate_audio`. Video trả về trong `b64_json`. Giá mỗi giây do quản trị viên tự nhập.

Khác 9Router: chat đi qua cổng tương thích OpenAI của Vertex AI thay vì API gốc, và khách không được dùng địa chỉ `gs://` hay `storage_uri`, vì Google đọc và ghi các tệp đó bằng quyền của chủ site.

## Tiết kiệm token

Vào **AI Gateway → Tiết kiệm token**. Mọi mục đều tắt sẵn và khi bật thì áp dụng cho mọi khách, ngay trước khi gửi cho nhà cung cấp:

- **RTK**: rút gọn kết quả công cụ trong hội thoại (git status, ls, find, tree, log build, pytest, go test, dòng lặp, mã màu). Kết quả của công cụ đọc file, git diff, git log, grep và kết quả báo lỗi được giữ nguyên.
- **Caveman**, **Ponytail**: thêm chỉ dẫn để model trả lời cô đọng hoặc viết ít mã. Khách sẽ thấy văn phong đổi, nên cân nhắc trước khi bật cho site bán API.
- **Lời nhắc riêng**: nhiều mẫu, mỗi lúc dùng một mẫu, gồm chỉ dẫn hệ thống và các cặp hỏi đáp mẫu.

Khách tắt RTK, Caveman và Ponytail cho từng request bằng header `X-Aigw-Token-Saver: off` (cũng nhận `X-9Router-Token-Saver`).

Các phần của 9Router không có ở đây: Headroom và PXPIPE (cần chạy thêm phần mềm ngoài PHP), REA allow (gỡ các đoạn quy định an toàn khỏi chỉ dẫn của client).

## Kết nối từ client

Thành viên tạo khóa ở trang AI Gateway (dạng `sk-aigw-...`). Base URL cho mọi client là `https://domain/v1`. Client Anthropic tự thêm `/v1/messages` nên sẽ gọi `/v1/v1/messages`; gateway gộp lại thành một `/v1` nên vẫn chạy đúng.

Claude Code:

```bash
export ANTHROPIC_BASE_URL="https://domain/v1"
export ANTHROPIC_AUTH_TOKEN="sk-aigw-..."
claude
```

Codex CLI (`~/.codex/config.toml`):

```toml
model_provider = "aigw"
model = "gpt-5"

[model_providers.aigw]
name = "AI Gateway"
base_url = "https://domain/v1"
env_key = "AIGW_API_KEY"
wire_api = "responses"
```

OpenAI SDK (Python):

```python
from openai import OpenAI
client = OpenAI(base_url="https://domain/v1", api_key="sk-aigw-...")
print(client.chat.completions.create(model="gpt-5", messages=[{"role": "user", "content": "Xin chào"}]).choices[0].message.content)
```

Anthropic SDK (Python):

```python
import anthropic
client = anthropic.Anthropic(base_url="https://domain/v1", api_key="sk-aigw-...")
print(client.messages.create(model="claude-sonnet-4-5", max_tokens=256, messages=[{"role": "user", "content": "Xin chào"}]).content[0].text)
```

Google GenAI SDK (Python), địa chỉ gốc không có `/v1`:

```python
from google import genai
client = genai.Client(api_key="sk-aigw-...", http_options={"base_url": "https://domain"})
print(client.models.generate_content(model="gemini-2.5-flash", contents="Xin chào").text)
```

Client Ollama: đặt địa chỉ máy chủ là `https://domain/v1` và gửi khóa trong header `Authorization: Bearer`.

Khóa có thể gửi qua `Authorization: Bearer`, `x-api-key`, `x-goog-api-key`, riêng đường dẫn `/v1beta` nhận thêm `?key=`.

## Cổng chuẩn Gemini và Ollama

| Endpoint | Việc |
|---|---|
| `GET /v1beta/models` | Danh sách model chat và embeddings theo định dạng Gemini |
| `POST /v1beta/models/{model}:generateContent` | Trả lời một lần |
| `POST /v1beta/models/{model}:streamGenerateContent` | Trả lời dạng luồng SSE |
| `GET /v1/api/tags` | Danh sách model theo định dạng Ollama |
| `POST /v1/api/chat` | Chat theo định dạng Ollama, mặc định trả luồng, `"stream": false` để nhận một lần |

Request được đổi sang Chat Completions nên dùng được với mọi model chat, combo và loại upstream, tính tiền như bình thường. Model giọng nói Gemini gọi qua `/v1beta` thì request và câu trả lời được chuyển nguyên, tính tiền như `/v1/audio/speech`.

Khác 9Router ở các điểm sau, vì bản gốc làm mất dữ liệu:

- Ảnh, khai báo công cụ, lần gọi và kết quả công cụ của client Gemini được giữ lại. 9Router chỉ chuyển phần chữ.
- Cổng Ollama trả đúng mã lỗi và nội dung khi không stream, chỉ gửi một dòng kết thúc và có số token. 9Router trả câu trả lời rỗng với mã 200 trong hai trường hợp đầu.
- Danh sách model là model thật khóa được dùng, và phải có khóa mới xem được.

Chưa hỗ trợ: `countTokens`, `embedContent`, `cachedContents`, `thinkingConfig`, `toolConfig` và `responseSchema` của Gemini; `/api/generate`, `format` và `think` của Ollama.

## Responses API và embeddings

`/v1/responses` chọn cách gọi theo loại upstream:

| Loại upstream | Cách xử lý |
|---|---|
| OpenAI, Tương thích OpenAI Responses | Chuyển thẳng, không sửa nội dung |
| Tương thích OpenAI, Gemini | Đổi sang Chat Completions rồi đổi câu trả lời về Responses |
| Anthropic, Tương thích Anthropic, Bedrock | Đổi sang Anthropic Messages rồi đổi về Responses |
| Trong danh mục | Chuyển thẳng nếu nhà cung cấp có Responses API cho model đó, không thì chuyển đổi |

Chiều ngược lại, upstream chỉ có Responses API (loại **Tương thích OpenAI Responses**, Perplexity Agent, các model GPT, Grok, Muse của OpenCode và Meta) phục vụ được cả client Chat Completions và Anthropic. Nhóm công cụ (`namespace`) và công cụ nhận văn bản tự do (`custom`) của Codex CLI được khai báo thành hàm thường khi gửi đi, câu trả lời được đổi lại đúng tên và loại ban đầu.

Trước đây upstream **Tương thích OpenAI** nhận nguyên request `/v1/responses`. Nay request được đổi sang Chat Completions, vì phần lớn máy chủ loại này không có Responses API. Máy chủ nào có và bạn muốn chuyển thẳng thì đổi loại upstream sang **Tương thích OpenAI Responses**.

`/v1/embeddings` dùng được với OpenAI, Gemini, Tương thích OpenAI và các nhà cung cấp trong danh mục có embeddings (Voyage AI, Jina AI, Mistral, NVIDIA, OpenRouter, Together, Fireworks, Nebius, Venice, TokenRouter, Vercel AI Gateway, Ollama Local). Tiền tính theo giá đầu vào của model. Nhà cung cấp không báo số token (Gemini) thì hệ thống ước lượng 3,5 ký tự một token. Model embeddings không có trong giá tham khảo nên được thêm ở trạng thái tắt, bạn nhập giá rồi bật. Combo không áp dụng cho embeddings.

## Ảnh, giọng nói, video và tìm kiếm web

| Endpoint | Việc | Tính tiền theo |
|---|---|---|
| `POST /v1/images/generations` | Tạo ảnh. Thêm `?response_format=binary` để nhận thẳng tệp ảnh | Số ảnh, cộng token nếu model có giá token |
| `POST /v1/audio/speech` | Đọc văn bản. `response_format` là `mp3`, `wav`... hoặc `json` để nhận base64 | Lượt gọi và số ký tự (giá vào tính cho 1 triệu ký tự) |
| `GET /v1/audio/voices?provider=elevenlabs&lang=vi` | Danh sách giọng của ElevenLabs, Inworld, Gemini | Miễn phí |
| `POST /v1/audio/transcriptions` | Chuyển giọng nói thành văn bản, gửi tệp dạng multipart | Số phút, cộng token nếu model có giá token |
| `POST /v1/videos/generations`, `edits`, `extensions` | Tạo video, trả về mã công việc | Số giây trong `duration` (không ghi thì tính 8 giây) |
| `GET /v1/videos/{id}` | Hỏi kết quả, trong vòng 7 ngày, chỉ người tạo xem được | Miễn phí |
| `POST /v1/search` | Tìm kiếm web, `provider` hoặc `model` là tên nhà cung cấp | Lượt gọi |
| `POST /v1/web/fetch` | Đọc nội dung một trang web | Lượt gọi |
| `GET /v1/models/image`, `tts`, `stt`, `embedding`, `image-to-text`, `web` | Danh sách model theo loại. `GET /v1/models` chỉ còn model chat và embeddings | Miễn phí |
| `GET /v1/models/{model}`, `GET /v1/models/info?id=...` | Tra cứu một model | Miễn phí |

Cách khai báo:

1. Thêm kênh từ danh mục và chọn **Thêm giá cho model mới khi lưu**. Loại model được điền sẵn.
2. Mở **Giá ảnh, giọng nói, video**, nhập **Giá mỗi đơn vị** cho từng model. Chỉ tìm kiếm web có giá tham khảo đi kèm.
3. OpenAI và Gemini khai báo ngoài danh mục cũng dùng được: ghi thêm tên model ảnh hoặc giọng nói vào ô Model phục vụ. Muốn tìm kiếm web qua hai nơi này thì thêm dòng `openai` hoặc `gemini`, đổi model tìm kiếm bằng `gemini=gemini-3-flash`, rồi thêm giá cho model cùng tên với loại **Tìm kiếm và đọc trang web**.

Lưu ý:

- Mỗi model chỉ gọi được qua endpoint đúng loại. Model chat gọi được endpoint ảnh, giọng nói nếu có giá token; nhà cung cấp không báo số token thì hệ thống ước lượng.
- Giọng đọc ghi trong `voice` hoặc sau tên model: `gemini-2.5-flash-preview-tts/Kore`.
- Combo dùng được cho ảnh, giọng nói, tìm kiếm và đọc trang. Fusion và Smart Router chạy như dự phòng, combo không áp dụng cho video.
- Tạo video lỗi 5xx thì không tự thử upstream khác, vì nhà cung cấp có thể đã tạo công việc và tính tiền.
- Tệp âm thanh lớn hơn `upload_max_filesize` hoặc `post_max_size` của PHP bị từ chối với mã 413. Mặc định PHP chỉ nhận 2 MB, hãy tăng hai giá trị này và `client_max_body_size` của Nginx nếu bán chuyển giọng nói.
- Tìm kiếm trên Google cần thay `{cx}` trong Base URL bằng mã công cụ tìm kiếm của bạn.
- `/v1/web/fetch` từ chối địa chỉ nội bộ. Máy chủ phải phân giải được tên miền.

Không có so với 9Router: Edge TTS và Google TTS miễn phí (lấy từ trang web, không có khóa API), giọng cài trên máy, ComfyUI, Topaz, AWS Polly, Veo qua Vertex, nhận giọng nói của NVIDIA và các nhà cung cấp dùng cookie.

## Kiểm thử

`tests/aigateway/mock_upstream.py` là upstream giả mô phỏng OpenAI, Anthropic và Bedrock (gồm cả eventstream có CRC), cùng các chế độ lỗi `/fail500`, `/fail503`, `/fail429`, `/fail401`, `/bad400`, `/earlyerr`, `/empty`, `/slow`. Không gọi nhà cung cấp thật nào và không tốn tiền.

```bash
python3 tests/aigateway/mock_upstream.py --port 9100 --log /tmp/mock.jsonl &
python3 tests/aigateway/run_tests.py --site http://localhost --user admin --password '...' \
    --sepay-key test-sepay-secret --mock-log /tmp/mock.jsonl
```

Trước khi chạy, thêm các kênh sau trong trang Kênh theo danh mục. Khóa API của Mock OpenAI là `sk-test-openai`, các kênh khác điền gì cũng được. Bedrock dùng Access key `AKIATESTTESTTEST` và để trống khóa API:

| Tiêu đề | Loại | Base URL | Ưu tiên | Model phục vụ |
|---|---|---|---|---|
| Mock lỗi 503 | Tương thích OpenAI | `http://127.0.0.1:9100/fail503/v1` | 999 | `mock-gpt`, `gpt-4o-mini=mock-gpt` |
| Mock OpenAI | Tương thích OpenAI | `http://127.0.0.1:9100/v1` | 990 | `mock-gpt`, `gpt-4o-mini=mock-gpt` |
| Mock Anthropic | Tương thích Anthropic | `http://127.0.0.1:9100` | 990 | `mock-claude`, `claude-3-5-sonnet=mock-claude` |
| Mock lỗi đầu luồng | Tương thích Anthropic | `http://127.0.0.1:9100/earlyerr` | 999 | `mock-claude` |
| Mock Bedrock | AWS Bedrock | `http://127.0.0.1:9100` | 990 | `claude-3-haiku=anthropic.claude-3-haiku-20240307-v1:0` |
| Mock chậm | Tương thích OpenAI | `http://127.0.0.1:9100/slow/v1` | 990 | `mock-slow=mock-gpt` |

Rồi khai báo giá cho các model `mock-gpt`, `mock-claude`, `mock-slow`, `gpt-4o-mini`, `claude-3-5-sonnet`, `claude-3-haiku` (`mock-claude` là 3,6 USD vào, 18 USD ra, 4,5 USD ghi cache, 0,36 USD đọc cache), cài module wallet, bật chế độ `wallet`, nhập SePay API key `test-sepay-secret` và một tài khoản ngân hàng giả. Bộ kiểm thử kiểm tra: xác thực khóa, ma trận 3 chuẩn client × 3 loại upstream có và không stream, tool calling 4 chiều, count_tokens, đổi tên model, ký SigV4, chuyển upstream khi lỗi 503 và lỗi đầu luồng, tính phí chính xác, giới hạn rpm, đồng thời, model được phép, hạn mức ngày, tắt và bật khóa, webhook SePay (sai khóa, đúng khóa, gửi lặp).

Kết quả trên NukeViet 5 cài thử: **47/47 bài đạt**.

`tests/aigateway/test_combos.py` kiểm tra combo với cùng tham số. Script tự tạo nhà cung cấp, giá và combo có tên chứa `tcombo`, chạy xong tự xóa. Không chạy cùng lúc với `run_tests.py` bằng một tài khoản admin vì phiên sau đăng xuất phiên trước. Kết quả: **58/58 bài đạt**.

`tests/aigateway/test_token_saver.py` kiểm tra phần tiết kiệm token. Kết quả: **17/17 bài đạt**.

`tests/aigateway/test_catalog.py` kiểm tra danh mục nhà cung cấp. Kết quả: **20/20 bài đạt**.

`tests/aigateway/test_responses.py` kiểm tra `/v1/responses` trên mọi loại upstream, upstream chỉ có Responses API và `/v1/embeddings`. Kết quả: **40/40 bài đạt**.

`tests/aigateway/test_media.py` kiểm tra ảnh, giọng nói, video, tìm kiếm web và tra cứu model. Kết quả: **44/44 bài đạt**.

`tests/aigateway/test_gemini_ollama.py` kiểm tra cổng chuẩn Gemini và Ollama. Kết quả: **38/38 bài đạt**.

`php tests/aigateway/test_relay.php` kiểm tra phần chuyển đổi giữa ba chuẩn OpenAI, Claude, Gemini, không cần site. Kết quả: **61/61 mục đạt**.

`tests/aigateway/test_vertex.py` kiểm tra Vertex AI, Veo, model dự phòng, thay ảnh bằng chữ và thử lại khi lỗi tạm thời, với Google được giả lập. Kết quả: **36/36 bài đạt**.

## Ảnh chụp màn hình

Trong `docs/aigateway/screenshots/`, chụp ở bản 5.0.13: `front-*.png` là phía người dùng, `admin-*.png` là phía quản trị (console và các trang còn ở quản trị NukeViet). Số liệu trong ảnh là dữ liệu kiểm thử với nhà cung cấp giả.

| Bảng điều khiển | Kênh |
|---|---|
| ![Bảng điều khiển](screenshots/admin-dashboard.png) | ![Kênh](screenshots/admin-channels.png) |

| Bảng giá | Cài đặt hệ thống |
|---|---|
| ![Bảng giá](screenshots/front-models.png) | ![Cài đặt hệ thống](screenshots/admin-settings.png) |

## Lưu ý và giới hạn

- Khi `/v1/responses` phải chuyển đổi, công cụ dựng sẵn của OpenAI (`web_search`, `file_search`...) và `previous_response_id` bị bỏ vì upstream không có chức năng tương ứng. Client cần gửi đủ lịch sử hội thoại trong `input` như Codex CLI vẫn làm.
- Điểm vào `aigw.php` nạp `mainfile.php` của NukeViet nên vẫn có thể đặt cookie phiên; gateway không dùng phiên và đóng phiên ngay để request chạy song song.
- Số token của `count_tokens` lấy từ upstream Anthropic; với upstream OpenAI là ước lượng.
- Giới hạn tốc độ dùng bảng MySQL, phù hợp một máy chủ hoặc vài máy dùng chung CSDL.
- Bạn chịu trách nhiệm tuân thủ điều khoản sử dụng của từng nhà cung cấp khi bán lại quyền truy cập API.

## Giấy phép

GNU/GPL phiên bản 2 trở lên, như NukeViet. Riêng `Console/`, `Relay/` và giao diện console chuyển từ [New API](https://github.com/QuantumNous/new-api) nên theo AGPL-3.0, xem phần Giao diện console. Phần combo, chuyển đổi Responses API, cổng chuẩn Gemini và Ollama, embeddings, ảnh, giọng nói, video, tìm kiếm web, tiết kiệm token, danh mục nhà cung cấp, giá tham khảo, phân loại lỗi và bảng khả năng model chuyển từ [9Router](https://github.com/decolua/9router), Copyright (c) 2024-2026 decolua and contributors, theo giấy phép MIT:

> Permission is hereby granted, free of charge, to any person obtaining a copy of this software and associated documentation files (the "Software"), to deal in the Software without restriction, including without limitation the rights to use, copy, modify, merge, publish, distribute, sublicense, and/or sell copies of the Software, and to permit persons to whom the Software is furnished to do so, subject to the following conditions:
>
> The above copyright notice and this permission notice shall be included in all copies or substantial portions of the Software.
>
> THE SOFTWARE IS PROVIDED "AS IS", WITHOUT WARRANTY OF ANY KIND, EXPRESS OR IMPLIED, INCLUDING BUT NOT LIMITED TO THE WARRANTIES OF MERCHANTABILITY, FITNESS FOR A PARTICULAR PURPOSE AND NONINFRINGEMENT. IN NO EVENT SHALL THE AUTHORS OR COPYRIGHT HOLDERS BE LIABLE FOR ANY CLAIM, DAMAGES OR OTHER LIABILITY, WHETHER IN AN ACTION OF CONTRACT, TORT OR OTHERWISE, ARISING FROM, OUT OF OR IN CONNECTION WITH THE SOFTWARE OR THE USE OR OTHER DEALINGS IN THE SOFTWARE.
