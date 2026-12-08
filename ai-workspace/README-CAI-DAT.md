# ProjifyLab v0.2.0 — bản tích hợp mở rộng (chưa nghiệm thu v1.0)

Đây là bản nâng cấp có mã thực thi từ v0.1.0. Không phải bộ full production đã nghiệm thu. Không chứa API key hay dữ liệu mẫu. Cài trên WordPress thử nghiệm trước, sao lưu database, wp-config.php và theme/plugin hiện có. Không ghi đè website đang hoạt động khi chưa thử nghiệm.

## Cài đặt
1. WordPress 6.5+, PHP 8.1+ (ưu tiên 8.3), mbstring, OpenSSL, cURL, MySQL/MariaDB, HTTPS, REST API và outbound HTTPS; cron thật. PHP memory 128–256 MB trở lên là mục tiêu thử nghiệm, chưa benchmark hosting. Timeout đủ cho từng request API 45–55 giây. Không cần PC/VPS/Runtime riêng.
2. Giải nén wp-content vào gốc WordPress hoặc cài hai ZIP riêng qua WP Admin. Không xóa wp-content cũ. Kích hoạt plugin ProjifyLab Core trước, theme ProjifyLab sau bằng admin chủ sở hữu. Nếu nâng cấp, dùng tính năng thay thế plugin/theme hiện tại; không xóa cơ sở dữ liệu.
3. Truy cập trang chủ, đăng nhập. Tắt cache trang/REST đã đăng nhập. Vào Cài đặt và kết nối OpenRouter, GitHub App và Google OAuth (các bước chi tiết trong phụ lục). Bật thêm Docs, Sheets, Slides API trong cùng Google Cloud Project nếu dùng công cụ văn phòng. Tạo doanh nghiệp, dự án, hội thoại.
4. Kiểm tra tác vụ AI đơn giản trước, rồi bật chế độ nhóm chuyên gia. Chỉ bật tự động hóa định kỳ sau khi đã kiểm tra Cron, quota và chi phí. Không dùng thông tin nhạy cảm trước khi kiểm định bảo mật và điều khoản xử lý dữ liệu của model.

## Kiểm thử hai chức năng trên nhánh AI Workspace

- Để thử truy xuất ngữ nghĩa, vào **Cài đặt → Điều phối AI & kiểm soát tài nguyên** và nhập ID model embedding OpenRouter. Cấp quyền AI cho doanh nghiệp và đánh dấu cho phép chia sẻ ở từng bản ghi cần dùng. Cron xử lý truy xuất trước bước trả lời. Chi tiết tác vụ hiển thị chế độ truy xuất và nguyên nhân khi chỉ dùng từ khóa. Cache vector có thời hạn tối đa 6 giờ. Cài đặt model trống cho phép chỉ tìm theo từ khóa.
- Để thử Design, tải ảnh PNG, JPEG hoặc WebP tối đa 1 MB lên dự án với loại **Ảnh thương hiệu**. Trong **Sản phẩm**, chọn SVG, chèn ảnh và mở **Chỉnh lớp SVG** để đổi tên, sắp xếp hoặc ẩn/hiện lớp ở cấp ngoài cùng. Lưu phiên bản trên Drive. Khi chèn, ứng dụng kiểm tra checksum ảnh và giữ dữ liệu ảnh gốc.
- Phần mô tả v0.2.0 bên dưới là tài liệu lịch sử của bản nền. Xem trạng thái hiện tại và các bước nghiệm thu trong báo cáo. [Báo cáo tiến trình](QA-V1.md)

## Chức năng bổ sung trong v0.2.0
- Điều phối thích ứng theo độ dài/từ khóa hoặc lựa chọn nhanh/nhóm. Mỗi tác vụ nhóm chạy kế hoạch, dự thảo, kiểm định, sửa tối đa một lần và kiểm định lại. Một bước = một request API. Lưu checkpoint, model thực dùng, token nếu API trả về, phân vai R/A/V, C/I tham vấn/thông báo dự kiến, S dành cho chủ sở hữu khi cần. V phải khác R để đánh dấu `ai_review_pass`; nếu thiếu verifier hoặc không đạt thì bàn giao bản dự thảo có cảnh báo. RACI-VS không phải hệ thống kiểm định thực nghiệm: C/I/S chưa có workflow riêng; không đánh giá AI là 10/10 thực tế.
- Chọn tối đa 3 model theo bước và model phản biện tùy chọn. Mặc định `openrouter/auto`; chưa có benchmark tự động để chọn model tối ưu. Lưu model thực tế từ API. Giới hạn số lượt gọi AI theo ngày, dừng nhận/chạy tác vụ mới. Không ngắt request đã gửi. Không phải giới hạn USD; đặt budget tại tài khoản OpenRouter nữa.
- Quyết định, yêu cầu khóa, kỹ năng/SOP, bộ nhớ dự án có thêm/sửa/lưu trữ và lịch sử phiên bản nội bộ. Ngữ cảnh truyền dữ liệu có hiệu lực theo phạm vi dự án, số lượng và độ dài có giới hạn; không phải RAG hoàn chỉnh. Khóa yêu cầu là tiêu chí instruction/AI review, không phải đảm bảo bất biến đầu ra.
- Artifact Workspace: tạo/sửa file md/txt/html/svg/csv/json, lưu mỗi bản riêng lên Google Drive, mở bản cũ và lưu thành phiên bản mới. Preview HTML/SVG tĩnh, iframe sandbox không script/network theo CSP; không cung cấp trình kéo thả layer hoặc live app có JS. Không render video. File native Docs/Sheets/Slides tạo qua Google API khi được cấp quyền, dùng nội dung nhập trực tiếp; Slides bố cục cơ bản. Không tự động xuất mọi định dạng Office từ file sinh AI.
- Cloud execution: gửi yêu cầu được xác nhận đến OpenRouter Responses API với web_search hoặc shell server tool; không chạy lệnh tại WP. Shell beta, tùy model/quota/workspace. Lưu văn bản kết quả và loại output, cho lưu thành artifact. Chưa tự tải file nhị phân từ sandbox hoặc gắn file Drive vào sandbox; chưa bảo đảm tác vụ dài quá timeout. Tham chiếu: https://openrouter.ai/blog/announcements/shell-tool/ .
- Tự động hóa giờ/ngày/tuần trên Cron, dùng hội thoại dự án và task queue. Nếu hội thoại bận, lượt định kỳ có thể bị bỏ qua. Thử lại checkpoint chỉ cho tác vụ chat mới nhất bị lỗi, cần người dùng xác nhận vì có thể phát sinh phí. Không đảm bảo exactly-once khi host ngắt giữa API và lưu kết quả.
- Mô phỏng quỹ có tính toán thực bằng PHP, không phải mô hình dự báo. R&D phân tích thông số hệ thống và số lỗi gần đây, tạo đề xuất trước/sau, phương án, rủi ro, kế hoạch test, duyệt/từ chối và hash phạm vi đề xuất. Có tùy chọn phân tích mỗi ngày. Duyệt đề xuất KHÔNG phải duyệt bản build; không tự merge/cập nhật production. Chưa có tự lập trình, staging, test/release/rollback tự động. Đây là giới hạn trọng yếu so với v1.0 yêu cầu.
- GitHub App dispatch workflow có lưu run ID nếu API trả về và kiểm tra trạng thái thực tế. Workflow phải được chủ sở hữu cấu hình trước. Không dùng GitHub Actions cho tác vụ ngoài phát triển phần mềm.

## Giới hạn còn lại / điều kiện nghiệm thu
Google Drive đang lưu file và phiên bản sản phẩm; tin nhắn và record vẫn lưu tại MySQL, hội thoại đồng bộ JSON Drive có giới hạn. Chưa chuyển Drive thành nguồn lưu bộ nhớ chính, chưa có RAG/embedding, công cụ biên tập đầy đủ, benchmark, tối ưu hạ tầng tự động, Evolution toàn hệ thống, nhiều nhân sự chạy song song, cơ chế tự phát triển và tự cập nhật an toàn. Không tuyên bố hoàn thành các mục đó. Chưa thử OpenRouter/Google/GitHub thật, chưa chạy trên WordPress/hosting thật, chưa audit bảo mật. PHP/JS lint không chứng minh runtime hoạt động. Không cài production.

## QA thực hiện
Kiểm tra cú pháp toàn bộ PHP/JS, cấu trúc ZIP; Chromium 6 viewport 320×640, 360×800, 390×844, 768×1024, 1024×768, 1440×900 với REST fixture. Kiểm tra chat, profile 8 tab, wizard, các trang mới (knowledge/artifact/task/intelligence/settings), form record/artifact/simulation, light/dark. Không phát hiện overflow ngang ở container kiểm tra hoặc JS exception trong các kịch bản đó. Chưa kiểm tra Safari/iOS, mọi nội dung dài hoặc kết nối API thật. QA-REPORT.json là kết quả kiểm tra trình duyệt, không phải test backend.

---
## Phụ lục: hướng dẫn OAuth, GitHub và Cron từ bản nền tảng
Phần dưới đây được giữ lại để tham khảo kết nối; các mô tả phạm vi v0.1.0 là lịch sử, không thay thế trạng thái v0.2.0 nêu trên.

# Phụ lục cài đặt — cấu hình kết nối kế thừa từ v0.1.0

Bản nền tảng chạy thử, không phải toàn bộ hệ thống AI tự vận hành đã hoàn thành. Không có dữ liệu minh họa được cài vào database. Không chứa API key. Chưa kiểm thử trên WordPress thật hoặc hosting người dùng, chưa kiểm thử live ba dịch vụ bên ngoài. **Cài trên website thử nghiệm / backup trước, không ghi đè website đang hoạt động.**

## 1. Bộ cài
- `wp-content/themes/projifylab`: theme độc lập, giao diện Chat-first, logo não nguyên mẫu từ prototype đã duyệt, nền đen/trắng/xám + xanh dương. Mobile bottom navigation, desktop sidebar.
- `wp-content/plugins/projifylab-core`: plugin REST API, database, queue và connector.
- Không cần Elementor, PC, VPS hoặc runtime riêng cho bản này.

## 2. Điều kiện và cài đặt
WordPress 6.5+; PHP 8.1+ (khuyến nghị 8.3), mbstring, OpenSSL, cURL, MySQL/MariaDB; HTTPS; REST API, outbound HTTPS, Cron thật; memory 128 MB trở lên, ưu tiên 256 MB; HTTP/PHP timeout đủ cho request model tối đa khoảng 45 giây. Upload giới hạn 8 MB, phụ thuộc hosting. Không cam kết hoạt động trên mọi shared hosting.

1. Cài WordPress sạch trên subdomain hoặc site thử nghiệm. Sao lưu file, DB và wp-config.php nếu dùng site sẵn có.
2. Giải nén bộ `wp-content` tại thư mục gốc của website, nơi có `wp-config.php`. Chỉ thêm 2 thư mục theme/plugin; không xóa wp-content đang có. Hoặc dùng 2 ZIP riêng cài qua wp-admin.
3. Đăng nhập wp-admin bằng tài khoản chủ sở hữu. Kích hoạt plugin **ProjifyLab Core** trước, sau đó kích hoạt theme **ProjifyLab**. Plugin gắn quyền sử dụng với ID tài khoản admin kích hoạt đầu tiên; không kích hoạt qua WP-CLI khi chưa có user.
4. Mở trang chủ. Giao diện yêu cầu đăng nhập WordPress; đăng ký tài khoản công khai nên tắt. Tắt cache trang và cache REST cho ứng dụng đã đăng nhập. Nếu REST nonce hết hạn, tải lại trang.
5. Vào Cài đặt → lưu OpenRouter API key; model mặc định `openrouter/auto`, có thể chọn ID từ danh mục. Model cần hỗ trợ JSON khi chạy Intelligent Setup. Tạo doanh nghiệp → trả lời câu hỏi → AI phân tích → sửa/chọn dự án và đội ngũ → xác nhận. Chọn dự án rồi chat.

## 3. Google Drive
- Tạo Google Cloud Project, bật Google Drive API, tạo OAuth client Web application. Cấu hình consent screen và test user nếu đang ở Testing; testing refresh token có thể hết hạn. Không dùng OAuth client desktop.
- Redirect URI: lấy đúng dòng hiển thị tại Cài đặt → Google Drive. Dạng `https://tenmien/wp-admin/admin-post.php?action=pla_google_callback`.
- Nhập Client ID và Secret, lưu, bấm Xác thực Google Drive. Phạm vi `drive.file`: file do ứng dụng tạo hoặc được cấp quyền. Không cấp quyền toàn bộ Drive mặc định.
- Lần đồng bộ/tải file đầu sẽ tạo thư mục ProjifyLab → ENT-id → PRJ-id. Tệp hội thoại JSON cập nhật theo ID, file người dùng tải lên lưu trực tiếp trên Drive qua PHP temp. Không cho public link tự động.
- WP vẫn lưu tin nhắn và metadata trong MySQL ở bản 0.1.0; Drive là bản đồng bộ nội dung, chưa phải kho bộ nhớ duy nhất. Mỗi hội thoại đồng bộ tối đa 2.000 tin/8 MB. Chưa có RAG/embeddings, tự đọc file đính kèm vào chat, lưu trữ lạnh, đồng bộ profile/tri thức toàn bộ hoặc Docs/Sheets/Slides API. Không đổi tài khoản Google trong khi đang dùng thư mục cũ; chức năng migration tài khoản chưa có.
- Lỗi đồng bộ không xóa dữ liệu cục bộ. Có nút đồng bộ thủ công trong Kho kiến thức khi chọn hội thoại.

## 4. GitHub
- Tạo GitHub App riêng, cài vào repo được phép. App ID, Installation ID, private key PEM nhập vào Cài đặt. Cấp Metadata read, Actions write nếu cần dispatch; chỉ cấp repo cần thiết. Không cấp toàn quyền hoặc quyền quản trị nếu không cần.
- Kiểm tra danh sách repository. Tác vụ → GitHub workflow: nhập `owner/repo`, tên workflow (ví dụ `build.yml`) hoặc ID, branch/tag, xác nhận. Workflow phải tồn tại và hỗ trợ `workflow_dispatch` không yêu cầu input bắt buộc ngoài ref.
- Bản này chỉ xác nhận GitHub chấp nhận yêu cầu dispatch, chưa theo dõi kết quả build, chưa ghi mã nguồn tự động, chưa thực hiện cập nhật production. Không dùng GitHub Actions cho xử lý ngoài phạm vi dự án phần mềm.

## 5. Cron, tài nguyên và bảo mật
- Queue ghi trạng thái `queued/running/done/failed/interrupted`. Browser yêu cầu chạy sau khi gửi chat, hoặc Cron chạy tác vụ chờ. Một request chat gọi một model; chưa điều phối đa model/đa agent thực tế. Nếu tác vụ bị ngắt sau 10 phút, Cron đánh dấu interrupted; không tự gọi lại gây phí kép.
- WP-Cron mặc định phụ thuộc lượt truy cập. Trên cPanel/DirectAdmin cấu hình cron mỗi phút hoặc theo mức host cho phép: `curl -fsS 'https://tenmien/wp-cron.php?doing_wp_cron' >/dev/null 2>&1`. Chỉ đặt `DISABLE_WP_CRON` trong wp-config.php khi cron thật đã chạy ổn. Nếu host khóa HTTP dài hoặc Cron, tác vụ có thể bị gián đoạn.
- API REST kiểm tra nonce WP + owner. Secret mã hóa AES-256-GCM với khóa dẫn xuất từ WP salts. Không gửi secret tới JS. Sao lưu wp-config.php an toàn cùng DB; đổi salts sẽ khiến secret cũ không đọc được. Đây chưa phải audit bảo mật độc lập. Không dùng dữ liệu thật nhạy cảm (đặc biệt hồ sơ y tế) trước khi kiểm thử quyền, chính sách dữ liệu AI và backup/restore.
- WP tables: `{prefix}pla_nodes`, `{prefix}pla_messages`. Không xóa dữ liệu khi deactivate. Xóa dự án/enterprise trong UI là soft delete, có thể khôi phục, không xóa Drive. Không tự động phát hành hoặc sửa Production.

## 6. Trạng thái chức năng
**Đã lập trình:** 8 khu vực UI; phân cấp Account/Enterprise/Project/Conversation; wizard 5 bước, AI hỏi/gợi ý và phân tích tổ chức (giới hạn 45 chức danh mỗi lượt), thêm/bỏ/sửa dự án đề xuất, lựa chọn và AI gợi ý đội ngũ dự án; profile 8 tab, mã nhân sự, liên kết người thật tùy chọn; chat OpenRouter, danh sách model, lịch sử model khi chỉ định nhân sự; queue cơ bản; đồng bộ hội thoại/file Google Drive; xác thực GitHub App/list repos/dispatch workflow; dark/light; quản lý trạng thái, lưu trữ và khôi phục dự án.

**Chưa hoàn thiện:** điều phối tự động đa agent và đa model theo bước, kiểm định RACI-VS/Quality Gate độc lập, truy xuất ngữ cảnh dài hạn liên dự án, Decision Center/Requirement Lock, Skill Library và Evolution Engine đầy đủ, công cụ nghiên cứu web/Sandbox, Studio chỉnh sửa/tạo file, tác vụ định kỳ tùy chỉnh, preview/staging/release/rollback tự động, Self-Development Engine, PWA install/offline. Intelligence Center hiển thị rõ các mục chưa hoạt động; không bịa kết quả. Không coi 10/10 là điểm thực tế: bản này chỉ có system instruction chung về trung lập, phản biện và giới hạn, chưa benchmark.

## 7. Kiểm tra UI thực hiện
Chromium với dữ liệu/API giả lập: 320×640, 360×800, 390×844, 768×1024, 1024×768, 1440×900. Kiểm tra Chat, Workforce, 8 tab profile, wizard doanh nghiệp (thêm chức danh/dự án), Settings, chuyển Light/Dark. Không phát hiện JS exception hoặc overflow ngang ở các container chính trong kịch bản. Các tab có scroll ngang chủ động; tiêu đề dài trong sidebar dùng ellipsis. PHP lint và Node syntax check đạt. Không phải kiểm thử API thực, WordPress, Safari/iOS hoặc mọi thiết bị/tình huống. Xem `QA-REPORT.json`.


## Bộ nhớ cấp doanh nghiệp và lịch đồng bộ

Trong Kho kiến thức, **Bộ nhớ doanh nghiệp** tách riêng khỏi **Bộ nhớ dự án**. Chỉ các dự án trực thuộc cùng doanh nghiệp được dùng chung. Bản ghi mới mặc định không chia sẻ cho AI; muốn sử dụng trong OpenRouter cần cả quyền AI của doanh nghiệp và quyền chia sẻ của từng bản ghi. Chỉnh sửa bộ nhớ phải gửi số phiên bản hiện tại (409 nếu đã có bản mới); bản cũ được giữ trong lịch sử.

API: POST /pla/v1/records với kind=memory và đúng một trong enterprise hoặc project. GET /pla/v1/state trả bản ghi của doanh nghiệp đã chọn và dự án đã chọn. Không hỗ trợ chuyển bản ghi sang phạm vi khác.

Cron quét hội thoại theo trang tối đa 50 ID, lưu con trỏ và dành tối đa mỗi lượt thứ tư khi hàng đợi AI bận cho đồng bộ bộ nhớ. Tác vụ lỗi không ngăn hội thoại tiếp theo. Khi khôi phục Drive, đối chiếu checksum, ID doanh nghiệp/dự án/hội thoại và checkpoint cùng cấu trúc bản ghi. Không tự xóa bản sao MySQL: lưu trữ dài hạn chỉ còn Drive vẫn là hạng mục mở.


## Điều phối AI dựa trên benchmark và đối chứng model

Trong Cài đặt → Điều phối AI, cấu hình tối đa 6 model ID và tùy chọn model phản biện. Bước lập kế hoạch hoặc phản biện có thể ưu tiên model có ít nhất 2 lần benchmark JSON khác nhau trong 30 ngày, đúng ID model thực tế, tối đa 5 mẫu mỗi model, đạt tối thiểu 75% tiêu chí. Chi phí/độ trễ chỉ phân hạng khi dữ liệu so sánh đầy đủ. Benchmark JSON không chứng minh trình độ chuyên ngành; bước viết nội dung vẫn dùng thứ tự cấu hình. Nhật ký lưu lý do chọn model và dữ liệu bằng chứng. Khi chưa có dữ liệu đủ, dùng cấu hình thông thường.

Tùy chọn đối chứng model thứ ba thực hiện thêm một checkpoint (có thể phát sinh chi phí), kiểm tra ID model thực tế khác cả model viết và model phản biện trước đó; nếu thiếu model, không đồng thuận hoặc alias trỏ về cùng model thì giữ trạng thái cần kiểm tra. Kiểm định AI luôn không thay thế bằng chứng kiểm thử khách quan. Chưa triển khai gọi model song song trên hosting: các checkpoint chạy tuần tự để giữ tải có giới hạn. Tính độc lập của nhân sự được kiểm tra lại trước và sau bước phản biện; không tự chuyển sang đội khác khi phân công đã bị thu hồi.


## Execution Engine: kiểm định, nghiệm thu và Cloud

- Lập tác vụ với R/A/C/I/V/S, phụ thuộc cùng dự án, và tiêu chí máy chủ có thể đánh giá (exists, equals, min, max).
- Tác vụ quan trọng phải có V khác R. Sau khi đạt tiêu chí, chủ sở hữu xác nhận gửi bằng chứng tới OpenRouter; worker thực hiện đánh giá AI theo checkpoint. Chỉ khi kiểm định đạt và chủ sở hữu xác nhận đã đối chiếu bằng chứng bên ngoài, tác vụ mới được đánh dấu hoàn thành. Tác vụ thông thường có thể yêu cầu ký duyệt riêng. S là nhân sự AI được phân công đề nghị ký duyệt, không phải tài khoản con hoặc chữ ký pháp lý.
- Mã SHA-256 ràng buộc phê duyệt với phiên bản tiêu chí, phân vai, phụ thuộc, bằng chứng và nhận xét kiểm định. Bằng chứng mới vô hiệu hóa ký duyệt cũ. Kiểm tra lại đội ngũ và phụ thuộc trước mỗi chuyển trạng thái. AI không tự chứng nhận đã chạy kiểm thử ngoài hệ thống.
- Cloud search/shell được xếp hàng qua REST 202 và request UUID; Cron gọi nhà cung cấp với timeout 25 giây. Không tự phát lại yêu cầu POST có kết quả chưa rõ; phải đối soát và xác nhận chi phí. HTTP 429 có backoff. Hủy tác vụ không có nghĩa hoàn tiền hoặc hủy request đã được nhà cung cấp nhận.
- Nội dung Cloud trả về được lưu kèm model, response ID, trạng thái và loại output, dưới trạng thái cần kiểm định. Có thể lưu bản kết quả vào Artifact Workspace. Chưa xác minh thực thi tool bằng API thật, chưa tích hợp toàn bộ luồng công cụ với DAG, và chưa triển khai song song.


## Artifact Studio: tài liệu Google và khôi phục phiên bản

Docs: văn bản UTF-8 tối đa 150 KB. Sheets: tối đa 100 dòng, 30 cột, giá trị RAW (chuỗi bắt đầu bằng dấu = giữ nguyên dạng văn bản). Slides: tối đa 30 slide, tiêu đề 160 ký tự, nội dung 1500 ký tự; từ chối nội dung vượt giới hạn thay vì cắt bớt. API thực hiện đọc lại nội dung và đối chiếu checksum theo cấu trúc chuẩn hóa; không xác minh bố cục hoặc chất lượng thiết kế. Sau khi chỉnh sửa ngoài Google, nút Đối chiếu nội dung kiểm tra lại bản gốc mà không ghi đè. Khi mất phản hồi tạo file, yêu cầu trùng UUID không tự tạo file lần nữa; cần đối soát thủ công nếu chưa có ID. Lượt ghi và đọc lại hiện vẫn dùng request đồng bộ có giới hạn thời gian.

Chọn phiên bản cũ và bấm Khôi phục phiên bản cũ để tạo phiên bản mới từ nội dung đã kiểm tra checksum; giữ nguyên tất cả phiên bản trước đó. Không sử dụng nội dung đang sửa trong trình soạn thảo để khôi phục. Phiên bản không có checksum hoặc file Drive bị đổi sẽ bị từ chối.

Tài liệu tham khảo API: https://developers.google.com/workspace/slides/api/samples/presentation ; https://developers.google.com/workspace/docs/api/concepts/structure ; https://developers.google.com/workspace/sheets/api/guides/values . Kiểm thử nhà cung cấp giả lập không thay thế nghiệm thu Google Workspace thật.


## Evolution Engine: kiến thức, SOP và chuyên môn nhân sự

Trong Kho kiến thức (bộ nhớ hoặc kỹ năng/SOP) và hồ sơ nhân sự, mở Cải tiến. Chọn trường, nguồn, bằng chứng, nội dung và lý do. Có thể nhập thủ công hoặc yêu cầu AI phân tích trường đã chọn và bằng chứng do chủ sở hữu cung cấp. Chỉ gửi AI khi người dùng xác nhận, doanh nghiệp cấp quyền và bản ghi kiến thức cho phép chia sẻ. Không gửi hồ sơ nhân sự thật, khóa API hoặc toàn bộ doanh nghiệp vào yêu cầu cải tiến này. Nguồn tự khai không được coi là bằng chứng đã kiểm chứng.

Đề xuất ở trạng thái pending, không sửa dữ liệu. Chủ sở hữu duyệt hoặc từ chối đúng digest. Phiên bản gốc, phạm vi và quyền được kiểm tra trước áp dụng. Chỉ cho phép content của skill/memory, hoặc summary/jd/sop/skills/duties của agent; không sửa mã nhân sự, UUID, quyền, ngân sách, model, yêu cầu khóa hoặc cấu hình hệ thống. Khôi phục tạo phiên bản mới, không ghi đè chỉnh sửa mới hơn. Nhật ký lưu nguồn, lý do, model, phiên bản và người duyệt. Các bản ghi kiến thức giữ lịch sử record_version và vô hiệu chỉ mục embedding cũ.

Đây là cơ chế cải tiến E4 có chủ sở hữu phê duyệt, chưa phải tự huấn luyện model, phát hiện lỗi toàn diện hay tự động triển khai hệ thống. Lượt đề xuất AI là request có giới hạn thời gian; kiểm thử provider giả lập, chưa nghiệm thu API thật.


Intelligence Center → Rà soát nhu cầu cải tiến: quét metadata theo trang tối đa 40 đối tượng, chỉ trong doanh nghiệp và dự án đã chọn. Tín hiệu gồm kỹ năng/nhiệm vụ/SOP chưa ghi, nội dung trống, thiếu nguồn và bản ghi chưa cập nhật hơn 90 ngày. Tín hiệu không chứng minh nội dung lỗi thời hay năng lực yếu; chủ sở hữu mở đối tượng để xem xét và tạo đề xuất. Không tự sửa hoặc gọi AI trong bước quét.


## Self-Development Engine: ứng viên nâng cấp và phục hồi

Intelligence Center → System Evolution → Ứng viên nâng cấp. Nhập run ID và commit SHA đầy đủ. Hệ thống dùng GitHub App để đọc metadata của đúng repository capt4780/projifylab, nhánh projifylab-ai-workspace và workflow ai-workspace-ci.yml. Chỉ chấp nhận CI success và đúng một artifact còn hạn, khớp SHA và có SHA-256 từ GitHub. Duyệt đánh giá staging ràng buộc với metadata và digest cụ thể; kiểm tra lại dữ liệu GitHub trước khi duyệt. Nếu rerun hoặc artifact thay đổi, cần tạo ứng viên mới. SHA-256 hiển thị là digest của archive Actions, chưa phải kiểm tra nội dung từng ZIP đã tải về. Không gọi API merge, dispatch triển khai hoặc ghi mã nguồn từ cơ chế này.

CI chạy bài diễn tập phục hồi độc lập trên bản sao WordPress cục bộ với prefix pla_recovery_. Tạo marker, sao lưu code và bảng SQL của riêng fixture, kiểm tra checksum, mô phỏng lỗi cú pháp plugin và thay đổi dữ liệu, xác nhận smoke thất bại, khôi phục code và SQL bằng shell/MariaDB không phụ thuộc plugin rồi kiểm tra lại REST và quyền owner. Backup giả lập không tải lên artifact. Bài diễn tập không phải quy trình phục hồi Production. Chưa có agent tự lập trình, staging hosting thật, tải/xác minh gói cập nhật trên hosting, bộ triển khai tự động, migration rollback Production hoặc bằng chứng API thật; các thao tác Production vẫn bị chặn.


## Autonomous AI: kiểm định đồng thời

Cài đặt → Điều phối AI: bật đối chứng model và tùy chọn chạy hai model kiểm định song song. Mặc định tắt. Với tác vụ team, sau khi có bản nháp, nếu có 2 model kiểm định cụ thể khác model viết và hosting có cURL multi, hệ thống đặt trước đủ hai lượt trong giới hạn ngày bằng một thao tác SQL, kiểm tra ngân sách khóa, rồi thực hiện hai HTTPS POST đồng thời tới endpoint OpenRouter cố định. Giới hạn mỗi request 22 giây, mỗi phản hồi 512 KiB, không theo redirect; dùng CA bundle WordPress. Không bật nếu cấu hình WP proxy. Hosting chặn truy cập ngoài vẫn được tôn trọng; transport trực tiếp không đi qua các filter HTTP WordPress khác, do đó cần nghiệm thu tương thích hosting trước khi bật. Thiếu năng lực transport/model thì dùng tuần tự và ghi rõ fallback.

Hai phản hồi lưu riêng model, generation, usage và nhận xét. Chỉ ai_review_pass nếu cả hai đạt, model thực tế khác nhau và khác model viết, generation khác nhau, nhân sự V còn hợp lệ và yêu cầu khóa được bao phủ. Kết quả vẫn cần kiểm định khách quan; không tự replay khi một phản hồi timeout, trùng model hoặc bất đồng. Worker lưu checkpoint trước dispatch; lượt không rõ kết quả không thể phát lại qua nút retry. CI có fixture TLS cục bộ dùng barrier xác nhận hai request tới đồng thời; tích hợp provider giả lập, chưa chứng minh độ trễ/chi phí/năng lực model trên API thật. Đây là song song ở bước kiểm định, không phải toàn bộ DAG hay mọi tác vụ.


## Advanced Memory: đọc lịch sử Drive và giải phóng bản sao MySQL

Kho kiến thức → Lịch sử lưu trên Drive: danh sách phân trang 20 đoạn, đọc trực tiếp đoạn đã xác minh (không ghi lại MySQL), hoặc khôi phục đầy đủ từng đoạn. Giải phóng bản sao là thao tác thủ công có xác nhận và SHA-256 cụ thể, không phải tác vụ Cron tự xóa. Chỉ thực hiện nếu Drive đang truy cập được, toàn bộ nội dung từ Drive khớp checksum/phạm vi, mọi hàng MySQL giống chính xác bản lưu, checkpoint đồng bộ đã đi qua đoạn đó và còn ít nhất 100 tin nhắn mới hơn. Xóa bản sao và ghi audit trong cùng giao dịch. Nếu Drive offline hoặc nội dung bị thay đổi, giữ nguyên MySQL. Phục hồi chèn đúng ID và byte nội dung, không ghi đè bản ghi khác. Sau khi giải phóng, cần Drive để đọc đoạn cũ; không coi checksum là bảo đảm Drive sẽ không bị mất/xóa về sau. Cần backup riêng trước khi dùng với dữ liệu thật.

Phần này chuyển các đoạn hội thoại cũ được chủ sở hữu chọn sang lưu nội dung trên Drive; ngữ cảnh chat gần đây vẫn từ MySQL. Chưa tự động giải phóng, chưa đưa toàn bộ knowledge/task/agent sang Drive, chưa nghiệm thu Drive thật.


## Professional Studio: chỉnh hình vector

Trong sản phẩm SVG, mở Chỉnh lớp SVG để thêm hình chữ nhật, hình tròn, văn bản (element vector gốc). Nút Thuộc tính cho phép chỉnh các tọa độ/kích thước phù hợp loại phần tử, opacity, fill/stroke HEX và nội dung text đơn giản. Giá trị số theo hệ tọa độ SVG; thuộc tính có CSS hoặc transform phức tạp có thể cần sửa mã nguồn. Không tái tạo, nén hoặc thay đổi href của ảnh raster. Chỉnh sửa chỉ nằm trong bản nháp cho tới khi lưu phiên bản lên Drive; xem trước iframe sandbox không chạy script. Chưa có canvas kéo thả trực tiếp hay Media renderer.

Hoàn tác/làm lại tối đa 8 snapshot trong giới hạn 2 triệu ký tự mỗi ngăn, chỉ áp dụng thao tác vector trong bản nháp hiện tại. Chỉnh sửa mã nguồn hoặc đổi phiên bản xóa lịch sử hoàn tác. Chế độ xem trước tĩnh 390/768/1440px hoặc vừa khung, cuộn ngang trong vùng xem trước nếu cần; không phải mô phỏng thiết bị thật và không chạy JavaScript.


## Autonomous Evolution: lịch rà soát và phản biện E3

Intelligence Center → System Evolution → Rà soát tự động. Mặc định tắt, chủ sở hữu bật/tắt và có thể bắt đầu lượt mới. Cron hiện có xử lý tối đa 20 đối tượng mỗi lượt, lưu cursor, chờ tối thiểu 60 giây giữa các trang, quét lại sau 24 giờ khi hoàn tất; lỗi đọc/khóa thì thử lại sau 5 phút. Không gọi AI, không tự sửa nội dung. Tín hiệu lưu riêng từng đối tượng và chỉ hiển thị đúng doanh nghiệp/dự án đang chọn. E1 ghi nhận thiếu metadata; E2 đóng tín hiệu khi điều kiện đã hết. Bỏ qua tín hiệu không xóa hồ sơ, chỉ mở lại khi điều kiện thay đổi. Đây không phải kiểm định năng lực.

E3 phản biện theo yêu cầu và xác nhận chia sẻ, dùng model cụ thể khác model đã đề xuất (nếu đề xuất AI); nếu model thực tế trùng, không coi là đồng thuận độc lập. Lưu nhận xét, rủi ro, model và usage vào đề xuất pending, cập nhật digest. Không tự áp dụng nội dung. E4 vẫn yêu cầu chủ sở hữu phê duyệt chính xác phiên bản. E5 thay đổi Production, bảo mật và quyền hạn bị chặn. Chưa có tự động tạo đề xuất chuyên môn, quyền AI phê duyệt độc lập, tiến hóa toàn bộ hệ thống hay nghiệm thu API thật. Lịch cần Cron thực tế hoạt động.


## Autonomous Development: R&D giao diện thử nghiệm

Intelligence Center → System Evolution → R&D giao diện. Chủ sở hữu nhập brief kỹ thuật, xác nhận một lượt gọi AI có thể tính phí và tạo nhánh thử nghiệm công khai. Không nhập bí mật hoặc dữ liệu doanh nghiệp; brief chỉ gửi đến OpenRouter và lưu nội bộ, không ghi vào commit GitHub. Mỗi lần chạy có UUID chống gửi trùng; chỉ một tác vụ R&D được chạy. Worker lấy SHA/tree của nhánh AI Workspace, đọc và xác minh blob CSS, yêu cầu AI chọn số nguyên cho tối đa ba token (padding card 16–24px, min-height button 42–48px, gap row 8–14px), tự chuyển đổi các số rồi tạo tree/commit/ref mới qua GitHub App. AI không tạo code thực thi. API dùng token giới hạn repository và quyền contents read/write theo từng bước; GitHub App cần được cấp các quyền đó. Không có lệnh merge, sửa workflow, xóa nhánh, ghi đè nhánh hoặc Production. Mỗi checkpoint chạy một thao tác remote (cộng cấp token nếu cần); không tự phát lại lần ghi hoặc lượt gọi AI khi gián đoạn. Có thể đối soát ref khi SHA đã biết.

CI cho nhánh projifylab-rd-<24 hex> chỉ kiểm thử một commit có parent thuộc lịch sử AI Workspace và khác đúng file CSS tại ba token; workflow dùng contents:read và không lưu credential checkout. Đây là kiểm soát cho nhánh do ứng dụng tạo, không phải bảo vệ chống người có quyền ghi GitHub sửa workflow; cần ruleset/quyền GitHub phù hợp trước dùng thật. UI hiển thị mẫu trước/sau 3 token, không phải bản staging hoàn chỉnh. Sau CI thành công, nhập run ID để tạo ứng viên gắn đúng nhánh và SHA, duyệt đánh giá staging như trước. Chưa có AI lập trình tùy ý, môi trường sandbox code tổng quát, preview hosting staging, triển khai hoặc rollback Production; gói CI vẫn không phải release. API thật chưa nghiệm thu.


## Kiểm tra sẵn sàng hosting và Cloud (preflight)

Intelligence Center → System Health → Kiểm tra sẵn sàng hệ thống. Màn hình hiển thị PHP, extension, bộ nhớ, InnoDB, HTTPS, Cron gần nhất, khả năng transport song song và trạng thái worker. Đây là kiểm tra cấu hình và dấu hiệu hoạt động, không phải load test. Kiểm tra từng dịch vụ theo xác nhận: OpenRouter đọc metadata key/hạn mức, Google đọc Drive storageQuota, GitHub App cấp token giới hạn repository rồi đọc nhánh AI Workspace. Không gửi dữ liệu doanh nghiệp hoặc prompt, không tạo file, không sửa repo, không gọi model tạo sinh. Chỉ lưu trạng thái và dữ kiện chọn lọc; không hiển thị token, nhãn key, raw response hay fingerprint. Kết quả hết hiệu lực sau 1 giờ hoặc đổi cấu hình. Phép kiểm tra chỉ đọc đạt không có nghĩa Docs/Sheets/Slides, tạo sinh AI, CI qua GitHub App, staging, backup/restore hoặc tải thực tế đã đạt. Không thay đổi trạng thái release BLOCKED. Các kiểm thử CI dùng provider giả lập.


## Dùng lịch sử Drive làm ngữ cảnh AI

Mở đoạn đã xác minh trong Lịch sử lưu trên Drive, chọn Dùng cho yêu cầu chat tiếp theo và xác nhận chia sẻ. Chỉ áp dụng cho yêu cầu đó trong đúng hội thoại. Worker đọc đoạn theo checksum ở checkpoint riêng, chọn tối đa 6 tin nhắn user/assistant theo từ khóa và độ mới trong đoạn, mỗi tin tối đa 2.000 ký tự, kèm ref và cờ rút gọn. Không gửi system message cũ, không tự phục hồi MySQL, không tìm hội thoại khác. Nội dung trích đoạn được cache tạm 15 phút (WordPress transient có thể nằm trong DB), xóa khi tác vụ kết thúc; không giữ nội dung nguồn trong metadata tác vụ, nhưng câu trả lời AI có thể trích lại nội dung và được lưu như bình thường. Quyền doanh nghiệp, phạm vi, checksum chỉ mục và cấu hình được kiểm tra lại trước mỗi checkpoint; nếu cache mất, đọc lại Drive. Drive không đọc được thì dừng tác vụ thay vì âm thầm bỏ ngữ cảnh đã chọn. Chưa có truy xuất tự động toàn kho Drive hoặc tìm kiếm semantic trên toàn bộ lịch sử. API thật chưa nghiệm thu.


## Advanced Developer Studio: gói mã nguồn nhiều file

Artifact Workspace → Developer Studio. Tạo gói tối đa 20 file văn bản UTF-8, 128 KiB/file, tổng 512 KiB. Hỗ trợ thư mục tương đối; từ chối đường dẫn nguy hiểm, tên trùng không phân biệt hoa thường, xung đột file/thư mục và tên thiết bị Windows. Mã nguồn lưu dưới dạng JSON đã kiểm chứng trên Drive, MySQL chỉ lưu metadata phiên bản và ID Drive. Mỗi lần lưu dùng UUID và phiên bản gốc, cấp trước ID Drive và giữ checkpoint để đối soát upload gián đoạn; không ghi đè phiên bản cũ. Đọc lại checksum, khôi phục bằng phiên bản mới, xuất ZIP file nguồn đã lưu bằng ZipArchive. Phiên bản đầu chưa xác minh hiển thị v0; lỗi upload cần giữ bản nháp để thử lại đúng UUID/nội dung. Gói giới hạn 30 phiên bản; chưa có dọn dẹp gói pending bị bỏ hoặc phân trang toàn bộ danh sách. Xem trước HTML/CSS tĩnh (index.html và stylesheet nội bộ), iframe sandbox, không chạy JS, PHP, build hoặc truy cập tài nguyên ngoài. Chưa có GitHub import/push/build tổng quát, code editor IDE nâng cao hoặc nghiệm thu API thật.

Trình xem trước Developer Studio dùng template inert trước khi chèn iframe, bỏ các thành phần thực thi/điều hướng và chặn tải tài nguyên ngoài bằng CSP. CSS nội bộ được chèn chỉ cho xem trước; gói ZIP giữ nguyên mã nguồn, không phải bản build đã kiểm định bảo mật. Chọn phiên bản cũ hiển thị rõ phiên bản đang mở và base hiện hành.


## GitHub Integration & Build Evidence

Artifact Workspace → Developer Studio → Nguồn GitHub & Build. Nhập owner/repo, SHA commit 40 ký tự và đường dẫn 1–20 file. GitHub App dùng token giới hạn repository, trước tiên kiểm tra danh tính repo rồi ràng buộc ID; đọc commit/tree và chọn file thường, không symlink/submodule. Nếu tree bị cắt hoặc file thiếu thì không tạo nguồn. Khi nhập, đọc từng blob trong request riêng, kiểm tra Git SHA-1, kích thước và UTF-8; chỉ mở bản nháp sau khi tất cả file được xác minh. Không tải code lên PHP runtime, không gửi AI. Snapshot chỉ lưu metadata; mã nguồn lưu Drive khi người dùng lưu bundle. Metadata phiên bản ghi nguồn GitHub và exact_selected_files chỉ true khi toàn bộ file đã chọn khớp bytes; bản chỉnh sửa không được coi là bản build của commit gốc. Nhập 1–20 file, không phải clone toàn repo.

Kiểm tra build: chọn snapshot, nhập run ID và đường dẫn workflow đã có. Dùng token actions:read giới hạn repo, đối chiếu repository ID, head repository, SHA, workflow và attempt, lưu lần quan sát mới nhất. Rerun không giữ kết luận thành công cũ. Artifact chỉ lưu metadata/digest do GitHub trả, không tải hay kiểm chứng bytes. Không tự dispatch, push, merge, deploy; không chứng minh bản nháp hoặc ZIP đã build. Lấy snapshot thực hiện nhiều GET có timeout giới hạn; chưa chuyển toàn bộ bước đọc sang Cron. API GitHub App/Drive thật chưa nghiệm thu.

Bằng chứng artifact thuộc run, không đảm bảo riêng từng attempt. Sau khi đọc danh sách artifact, kiểm tra lại run để từ chối kết quả bị trộn khi có rerun đồng thời. Không cho trạng thái cũ hơn thay thế attempt mới. Kiểm thử lưu/khôi phục nguồn GitHub cùng revision Drive, và giao diện nhập nguồn/bằng chứng build trên màn hình nhỏ.


## Autonomous Build & Source Control (giới hạn an toàn)

Developer Studio → chọn phiên bản Drive đã lưu, đã sửa từ snapshot GitHub → Chuẩn bị commit sandbox. Chỉ repo có tên kết thúc -pla-sandbox, private, không fork/archived/disabled; chặn repo ProjifyLab chính cả tên và ID. Chỉ sửa đúng tập file đã chọn có mode 100644, định dạng HTML/CSS/MD/TXT; không thêm/xóa file hoặc sửa workflow, cấu hình build hay executable. Snapshot cũ thiếu mode cần chọn lại. GitHub App cần contents:read/write trên đúng repo ID. Xác nhận chuẩn bị có thể tạo Git object chưa có ref trong repo riêng tư. Worker đọc và kiểm tra checksum Drive, tạo tree chỉ chứa thay đổi, đối chiếu toàn bộ non-directory entries của tree gốc và tree ứng viên (không chấp nhận tree truncated), tạo commit có đúng parent. Sau đó dừng ở awaiting_approval, hiển thị SHA, file và nhánh dự kiến. Chủ sở hữu duyệt digest chính xác và xác nhận sandbox không chứa dữ liệu/secret hoặc luồng Production; tạo nhánh mới bằng POST ref, không ghi đè, không merge, không sửa workflow. Việc tạo nhánh có thể kích hoạt workflow push hiện có của repo, đây không phải sandbox cách ly runner do ứng dụng kiểm soát. Không tự dispatch, không bảo đảm build được chạy. Gián đoạn ghi không tự replay; ref chưa xác nhận có thể đọc đối soát chính xác và tạo snapshot commit mới để kiểm tra Actions. Không có deploy Production, không kiểm chứng bytes artifact. CI sử dụng mock GitHub/Drive; API thật, quản lý ruleset, repository sandbox thực tế và nghiệm thu vẫn còn thiếu.


## Professional Media Studio — timeline ảnh cục bộ

Artifact Workspace → Media Studio (cần chọn dự án). Nhập tối đa 6 ảnh PNG/JPEG/WebP đã có trên thiết bị, 8 MiB và 4 triệu pixel/ảnh. Kiểm tra chữ ký định dạng và decode; từ chối SVG, URL ngoài và file không đọc được. Chọn 16:9 (1280×720), 9:16 (720×1280) hoặc 1:1 (720×720), sắp xếp cảnh, chỉnh 1–5 giây/cảnh, caption tối đa 80 ký tự, cắt hoặc hòa tan 0,5 giây. Ảnh được hiển thị toàn khung theo tỷ lệ gốc (letterbox), không ghi đè file nguồn. Xem trước/scrub, phát hoặc dừng; xuất WebM không âm thanh qua Canvas Capture và MediaRecorder khi trình duyệt hỗ trợ, tối đa 30 giây theo thời gian thực. Chỉ đưa link tải khi blob không rỗng và khung hình đầu giải mã đúng kích thước; chưa xác minh toàn bộ khung hình, thời lượng chính xác hoặc chất lượng mã hóa. Hủy, thoát modal, đổi tab hoặc sửa timeline sẽ hủy kết quả tương ứng; thu hồi URL và dừng track. Không gửi media ra ngoài, không dùng PHP để mã hóa, không tiêu tốn token. Bản nháp ảnh cục bộ mất khi đóng; chưa hỗ trợ AI media generation hoặc render backend. Chromium CI có bài thử thật về EBML và decode, kiểm tra mobile; Safari/iOS/Android và hosting thật vẫn cần nghiệm thu.


### Timeline Drive có phiên bản

Trong Media Studio, chọn ảnh thương hiệu đã tải vào đúng dự án (tối đa 1 MiB/ảnh theo kho thương hiệu, 4 MP theo Studio). API đọc byte gốc khớp checksum; trình duyệt kiểm tra SHA-256 lần nữa trước khi decode (HTTPS). Timeline dùng toàn bộ ảnh thương hiệu có thể lưu bản manifest JSON tối đa 16 KiB vào Artifact Workspace với format media, mỗi cảnh chỉ chứa ID ảnh, SHA-256, thời lượng, chú thích và chuyển cảnh. Không sao chép byte ảnh vào manifest. Server kiểm tra schema, phạm vi dự án, checksum metadata và giới hạn; lưu và đọc lại manifest theo cơ chế phiên bản Artifact hiện có, từ chối base_version cũ. Mở phiên bản trước chỉ thay bản nháp sau khi tải/kiểm tra tất cả ảnh; nếu ảnh bị đổi hoặc mất, giữ bản nháp hiện tại và báo lỗi. Lưu từ phiên bản trước tạo revision mới. File cục bộ không tự upload và không thể lưu timeline chứa file cục bộ; xuất video cục bộ vẫn được. Chưa lưu file video Drive. Timeline có video hoặc nhạc cục bộ không thể lưu theo cơ chế tham chiếu ảnh thương hiệu. API Drive thật cần nghiệm thu.


### Media Studio — video, nhạc nền và MP4 native

Timeline cục bộ tối đa 6 cảnh ảnh/video, 30 giây tổng. Clip MP4/WebM phải giải mã được trên thiết bị, metadata hữu hạn 1–60 giây, tối đa 32 MiB/clip, 64 MiB tổng video, 4 MP/khung. Chọn điểm bắt đầu và đoạn dài 1–5 giây, phát thử, scrub, sắp xếp và ghép ảnh. Cảnh liền video dùng cắt, fade chỉ giữa hai ảnh. Video nguồn luôn tắt tiếng. Thêm một WAV/MP3 tối đa 8 MiB, 60 giây, 2 kênh, decode cục bộ Web Audio và chỉnh âm lượng 0–100%; không loop. Khi xuất, nhạc kết nối MediaStreamDestination, không phát ra loa, không gọi API hoặc máy chủ. WebM dùng encoder native; MP4 chỉ bật nếu MediaRecorder quảng bá hỗ trợ, codec thực tế do trình duyệt quyết định; nếu lỗi runtime không cung cấp tệp giả, có thể xuất WebM. Đối chiếu chữ ký container và giải mã khung đầu đúng kích thước. CI bổ sung nguồn video và tone thật, ffprobe/FFmpeg kiểm tra track audio/video, sample không im lặng và màu hình của clip cắt/ảnh; MP4 kiểm tra tương tự nếu encoder CI thực sự hoạt động. Không khẳng định mọi thiết bị đều xuất MP4. Giữ cửa sổ hoạt động khi xuất; trễ decode đáng kể hủy xuất. Không lưu video/nhạc cục bộ hoặc kết quả xuất lên Drive; bản nháp có video/nhạc không được lưu nhầm vào manifest ảnh thương hiệu.

### Autonomous Execution – bản kết quả AI theo tiền đề

- Tạo tác vụ objective, chọn một R, nhập chỉ dẫn cụ thể, đánh dấu tự tạo bản kết quả AI và xác nhận dữ liệu/chi phí. Worker WordPress tự xếp hàng khi mọi tiền đề cùng dự án ở trạng thái hoàn thành; không cần máy chủ riêng.
- Worker kiểm tra lại phạm vi, phân công, quyền AI trước và sau yêu cầu. Chỉ gửi chỉ dẫn, tiêu đề, vai trò, tiêu chí và tiêu đề tiền đề; không tự gửi bằng chứng hoặc kết quả riêng của tiền đề.
- Bản kết quả AI không phải bằng chứng kiểm thử. Chủ sở hữu nộp bằng chứng, hệ thống kiểm định tiêu chí, V kiểm định độc lập nếu critical, rồi chủ sở hữu nghiệm thu. Tác vụ chờ có thể hủy; lỗi/gián đoạn cần kiểm tra trước khi tạo lượt mới. Không tự ghi Drive/GitHub hay thực thi mã.

### AI lập kế hoạch mục tiêu

- Trong Tác vụ, chọn AI lập kế hoạch; nhập mục tiêu và đồng ý gửi mục tiêu/mã, ID, chức danh đội ngũ. AI đề xuất tối đa 10 bước theo thứ tự topo, mỗi bước có một R/A, V độc lập nếu critical, tiêu chí kiểm định và tiền đề.
- Xem nội dung đề xuất, duyệt đúng digest và đồng ý chi phí thực thi riêng. Backend kiểm tra lại nhân sự, phạm vi và đồ thị, rồi tạo toàn bộ tác vụ objective trong một giao dịch. Chưa duyệt không tạo tác vụ con; lặp duyệt bị chặn.
- Trạng thái hoàn thành của kế hoạch chỉ xác nhận đã tạo các tác vụ con. Mỗi tác vụ vẫn cần bằng chứng và nghiệm thu; không tự ghi công cụ ngoài.

### Bàn giao nội dung giữa nhân sự AI

- Khi lập tác vụ tự động hoặc duyệt kế hoạch AI, chọn quyền nhận bàn giao nếu muốn sử dụng nội dung được công bố từ các tiền đề trực tiếp cùng dự án. Mặc định tắt; không truyền bằng chứng, nhật ký hoặc toàn bộ lịch sử.
- Khi nghiệm thu tác vụ nguồn, chủ sở hữu có thể chọn công bố nội dung chính xác trong ô bàn giao (1–8.000 ký tự, giữ nguyên văn bản/code). Nội dung được gắn digest với người nghiệm thu và phiên bản signoff. Không tự công bố toàn bộ bản nháp.
- Tác vụ nhận tải nội dung đã được cấp quyền, kiểm tra scope, digest, signoff và trạng thái done trước mỗi lượt AI; ghi audit và mã ref nguồn. Tối đa 30.000 ký tự tổng bàn giao, không tự cắt nội dung. Nếu nguồn bị thu hồi trước lượt chạy, chỉ nhận tiêu đề; nếu quyền thay đổi trong lượt chạy, không lưu bản kết quả. Thu hồi không xóa dữ liệu đã gửi tới nhà cung cấp.
- Bàn giao hiện là văn bản checkpoint, chưa tự đồng bộ artifact Drive hoặc ghi vào công cụ bên ngoài.

### Bàn giao file Artifact Drive theo phiên bản

- Tác vụ nguồn khi nghiệm thu có thể cấp quyền một file MD/TXT/CSV/JSON đúng phiên bản, ID và SHA-256 đã kiểm chứng trong Artifact Workspace. Tác vụ nhận cần đồng ý riêng quyền nhận file, mặc định tắt. Áp dụng cho tiền đề trực tiếp cùng dự án, tối đa hai file UTF-8 16.000 byte/file.
- Worker tải bytes từ Drive qua token hiện có, kiểm tra checksum, kích thước, UTF-8 và scope; không tự lấy phiên bản mới, không cắt file. Nếu không xác minh được, dừng trước yêu cầu AI. Kiểm tra quyền lại sau tải và sau AI call. Thu hồi không xóa dữ liệu đã gửi.
- Chỉ lưu pin, digest, grant, ref và audit trong WordPress; không nhân bản file Drive thành bản ghi MySQL. Bản kết quả AI vẫn là checkpoint hiện có. Chưa hỗ trợ file nhị phân, Google Docs native, tự viết vào Drive hoặc bàn giao file lớn.

### AI Tool Execution — tạo file văn bản Drive

- Hồ sơ nhân sự > Công cụ: cấp quyền tạo file Drive (mặc định tắt). Khi lập tác vụ tự động, chọn cho R đề xuất công cụ. AI chỉ đề xuất tạo file mới MD/TXT/CSV/JSON tối đa 16.000 byte từ chính bản nháp; không tự ghi, không ghi đè.
- Chủ sở hữu xem chính xác nội dung, định dạng và checksum rồi duyệt hoặc bỏ qua; duyệt được gắn digest, task, dự án, R và byte nội dung. Kiểm tra lại quyền nhân sự, tiền đề, bàn giao và phạm vi trước khi ghi.
- Worker cấp ID Drive trước, lưu intent rồi thực thi ghi file mới và đọc lại kiểm tra SHA-256. Nếu mất phản hồi, đối soát bằng cùng ID chỉ đọc, không phát lại POST. Sản phẩm chỉ đăng ký khi đã xác minh; tác vụ vẫn cần bằng chứng và nghiệm thu. Quá trình bị gián đoạn có thể cần đối soát thủ công; thu hồi không xóa dữ liệu đã ghi.
- Chưa tự cấp quyền cho kế hoạch AI, chưa thực thi GitHub/Google Workspace native qua engine, chưa có kiểm thử API thật.

### AI Tool Execution — Google Workspace native

- Hồ sơ Công cụ cấp quyền Workspace độc lập với quyền tạo file văn bản. Tác vụ tự động có thể bật quyền đề xuất Docs (văn bản), Sheets (JSON mảng dòng), Slides (JSON title/body), tối đa 16.000 byte. AI chỉ chọn một công cụ có trong danh sách được cấp.
- Chủ sở hữu duyệt đúng digest chứa cả SHA bản nháp và digest nội dung chuẩn hóa. Worker lưu request key trước khi tạo; dùng native Office API, Sheets RAW, kiểm tra quyền trước tạo file/resize/điền nội dung và đọc lại xác minh.
- Nếu tạo hoặc ghi chưa xác nhận, không tự phát lại. Đối soát chỉ đọc theo file đã ghi nhận bằng request key. Khi chưa xác định ID từ nhà cung cấp, cần đối chiếu ngoài ứng dụng; không tạo bản trùng. Thu hồi quyền trong lúc tạo sẽ chặn các thao tác điền nội dung tiếp theo.
- Kết quả xác minh được liên kết vào tác vụ, file native nằm trong Kho kiến thức; vẫn cần Quality Gate và nghiệm thu. Chưa có chỉnh sửa tài liệu native bất kỳ, tự tích hợp GitHub, hoặc nghiệm thu API thật.

### AI Developer Execution — gói mã mới

- Hồ sơ nhân sự > Công cụ: quyền tạo gói mã mặc định tắt, độc lập với Drive văn bản và Workspace. Tác vụ tự động phải bật quyền tương ứng. AI chỉ đề xuất JSON mảng `path/content` tối đa 16.000 byte; dùng bộ kiểm tra đường dẫn, trùng tên và UTF-8 của Developer Studio.
- Chủ sở hữu duyệt đúng digest bản nháp và checksum gói mã chuẩn hóa. Worker giữ request key cố định, kiểm tra quyền trước tạo thư mục và ghi, lưu phiên bản v1 vào Drive, đọc lại SHA-256 rồi liên kết ID gói với tác vụ. Gói nằm trong Developer Studio của dự án. Việc mất phản hồi chỉ được đối soát đọc lại theo intent đã lưu, không tự tạo hay tải lên bản trùng.
- Chỉ tạo gói mới, chưa sửa gói cũ từ AI, chưa thực thi mã hay tạo commit GitHub từ tác vụ. Không chuyển trạng thái tác vụ thành done; vẫn phải có Quality Gate và nghiệm thu. Chưa kiểm thử API thật.

### AI Developer Execution — sửa phiên bản mã

- Cấp quyền sửa gói mã riêng cho nhân sự R trong hồ sơ Công cụ. Lập tác vụ tự động, chọn gói và phiên bản hiện tại trong dự án, đồng ý gửi nội dung tới OpenRouter. Không kết hợp công cụ tạo sản phẩm khác. Mặc định không cấp quyền; không đưa thông tin bí mật vào mã.
- Chốt ID, phiên bản và SHA-256; tải đúng phiên bản đã chọn, xác minh checksum, giới hạn 16 KB cho nguồn và bản nháp. Chỉ sửa nội dung đúng tập đường dẫn; không thêm, xóa hoặc đổi tên file. Hiển thị các đường dẫn thay đổi và đối chiếu nguyên văn trước/sau trước khi phê duyệt.
- Duyệt digest chứa đích, phiên bản, checksum và thay đổi. Worker kiểm tra pin, quyền và nguồn một lần nữa, lưu phiên bản bất biến mới (giữ phiên bản cũ), duy trì tham chiếu snapshot GitHub nếu có. Từ chối phiên bản đã lỗi thời. Nếu mất phản hồi chỉ đối soát bằng intent, không tải lại. Vẫn yêu cầu Quality Gate và nghiệm thu; chưa chạy mã, tự commit GitHub hoặc kiểm thử API thật.

### AI Developer Execution — nối kết quả đã nghiệm thu với GitHub sandbox

- Tác vụ AI sửa gói mã có nguồn GitHub đã xác minh phải vượt Quality Gate và được chủ sở hữu nghiệm thu. Từ chi tiết tác vụ, xác nhận chuẩn bị commit sandbox; backend lấy đúng ID/version/checksum kết quả, khóa digest nghiệm thu và phê duyệt công cụ. Cùng tác vụ/phiên bản chỉ tạo một ứng viên. Repo và tập đường dẫn vẫn theo chính sách Source Control (HTML/CSS/MD/TXT, private -pla-sandbox, không repo chính).
- Worker xác minh nguồn, tạo tree và commit theo checkpoint, kiểm tra toàn bộ tree; chưa tạo nhánh cho đến khi chủ sở hữu duyệt SHA và đồng ý rõ với tác động workflow push hiện có. Kiểm tra lại nguồn nghiệm thu trước mỗi ghi. Không merge, update nhánh hiện hữu, đổi workflow hoặc deploy.
- Ứng viên đã publish có nút tìm run đúng commit, nhánh và event push (tối đa 20); chỉ đọc metadata bằng token actions:read giới hạn đúng repo. Có thể xác minh run/artifact theo cơ chế GitHub Studio hiện có. Chưa tự phân tích log/đề xuất sửa lỗi hoặc tự chạy lại workflow; chưa nghiệm thu API thật.

### Self-Fix Engine — phân tích và đề xuất sửa build thất bại

- Trong bằng chứng GitHub Actions đã ghi nhận, chọn phân tích lỗi của ứng viên AI sandbox thất bại. Đọc job/step metadata đúng repository, SHA, branch, run và attempt; kiểm tra run trước/sau khi đọc jobs. Chỉ lấy tối đa 30 job, 100 step/job và 12 KB metadata lỗi; hiển thị nếu danh sách chưa đầy đủ. Không tải raw log archive, không lấy secret hoặc artifact bytes.
- Chủ sở hữu xem metadata, có thể nhập đoạn log đã tự lọc bí mật tối đa 3 KB, xác nhận gửi cả metadata/đoạn log và phiên bản mã đúng SHA tới OpenRouter. RACI-VS và hội thoại kế thừa tác vụ gốc; mỗi ứng viên chỉ tạo một tác vụ Self-Fix, retry cùng digest không nhân bản. Giới hạn dòng kế thừa 3 lượt sửa.
- Worker đối chiếu báo cáo lỗi lại trước lượt AI và trước lưu mã. AI trả giả thuyết nguyên nhân (không phải bằng chứng kiểm thử) và đề xuất sửa nội dung đúng tập file; nếu thiếu dữ liệu chỉ trả phân tích. Duyệt lưu phiên bản, Quality Gate (reviewed_patch là chủ sở hữu xác nhận đã review bản sửa, không phải build thành công), nghiệm thu và duyệt SHA sandbox vẫn riêng biệt. Gói sửa giữ nguồn GitHub ban đầu để tạo ứng viên mới tích lũy thay đổi. Chưa tự thu thập raw logs, tự rerun workflow, tự merge/deploy hoặc kiểm thử API thật.

### Self-Development Engine — từ tín hiệu rà soát đến cải tiến đã duyệt

- Rà soát định kỳ vẫn chỉ phát hiện metadata (thiếu kỹ năng/nhiệm vụ/SOP, thiếu nguồn, nội dung trống hoặc đến hạn rà soát). Chủ sở hữu chọn **AI đề xuất từ tín hiệu**, xem trường hiện tại, nhập dữ kiện đã kiểm tra và xác nhận chia sẻ tới OpenRouter. Không tự suy diễn năng lực hay tạo sự kiện từ metadata.
- Một yêu cầu chỉ nhắm tới một trường đã được phát hiện, gắn ID/digest tín hiệu và phiên bản hồ sơ. Lưu intent trước khi gọi AI, không gọi trùng khi gửi lại cùng yêu cầu; nếu phản hồi không xác nhận thì không tự phát lại. Có thể chuyển sang đề xuất thủ công. Không áp dụng cho hồ sơ khóa hoặc thay đổi quyền/model/production.
- AI chỉ tạo đề xuất E4 chờ chủ sở hữu, có thể phản biện E3 độc lập; khi tín hiệu bị bỏ qua, điều kiện hoặc phiên bản thay đổi, từ chối áp dụng bản đề xuất cũ. Phê duyệt và khôi phục giữ lịch sử; sau thay đổi, engine rà soát lại metadata, đóng/tái mở tín hiệu nếu điều kiện thay đổi. Chưa có tự động cập nhật code production hoặc kiểm thử API thật.

### System Health — sức khỏe vận hành và hiệu suất ghi nhận

- Intelligence Center → System Evolution → Sức khỏe vận hành. Chọn doanh nghiệp, dự án đang hoạt động và kỳ 7/30/90 ngày. Tổng hợp trạng thái hiện tại của tác vụ cập nhật trong kỳ, chỉ trong hội thoại đang hoạt động; không phải lịch sử chuyển trạng thái. Đếm Quality Gate của tác vụ mục tiêu và nghiệm thu của chủ sở hữu riêng biệt.
- Tổng hợp lượt phản hồi model có timestamp trong kỳ từ log hiện có, bỏ trùng generation + model trong cùng tác vụ. Cộng token tổng của lượt có số liệu, không cộng lại usage cấp tác vụ; thời gian phản hồi chỉ tính mẫu có latency. Log lỗi yêu cầu, phân công R và lượt thực thi của nhân sự là các chỉ số riêng; không gán log sang nhân sự doanh nghiệp khác. Không suy ra chi phí, năng lực hoặc điểm performance.
- Giới hạn 200 tác vụ mới cập nhật nhất, 100 log cuối/tác vụ và payload 64 KiB/tác vụ; hiển thị phần mẫu thiếu, không coi mẫu là toàn bộ lịch sử. Tín hiệu rà soát gồm thất bại/gián đoạn lặp lại (ít nhất 3 và 20% số kết thúc), ít nhất 2 Quality Gate chưa đạt, kết quả chưa xác nhận hoặc dữ liệu chưa đầy đủ. Không tự chẩn đoán nguyên nhân, gọi AI, sửa hồ sơ, gửi raw log hoặc triển khai thay đổi.

### AI Performance Optimization Engine — đề xuất thử nghiệm theo bằng chứng

- Sức khỏe vận hành → AI phân tích & đề xuất tối ưu. Mở preview số liệu tổng hợp đúng dự án/kỳ; thêm phân nhóm log phản hồi theo bước thực thi và model. Không gửi nội dung tác vụ, raw log, tên dự án, tên vai trò hoặc ID database nhân sự. Chỉ mã nhân sự PLA đúng định dạng, model ChatGPT/Gemini đủ điều kiện, thống kê tổng hợp; giới hạn 12 model, 20 nhân sự, 24 nhóm bước/model và báo rõ phần lược bỏ.
- Chủ sở hữu xác nhận đúng digest và chia sẻ dữ liệu tổng hợp; một lượt OpenRouter theo giới hạn ngân sách hiện có, dùng model cụ thể ChatGPT/Gemini từ cấu hình. Không gửi tự động. Intent trước gọi AI; cùng dự án/kỳ/digest không gọi lại, kể cả gián đoạn; thay đổi mẫu cần xác nhận mới. Không chấp nhận tham chiếu ngoài mẫu hoặc model đề xuất ngoài danh sách đã cấu hình.
- E3: trả tối đa 5 giả thuyết/đề xuất thử nghiệm với tham chiếu, cách kiểm chứng và rủi ro. Mẫu không tương đương không chứng minh model tốt hơn; chưa đo chi phí thật, không suy diễn hiệu suất hoặc mức tiết kiệm. Lưu bản số liệu đã gửi cùng đề xuất. Chủ sở hữu chấp nhận/từ chối theo digest, lý do và audit; kế hoạch cũ không được chấp nhận nếu mẫu hoặc danh sách model thay đổi. Chấp nhận chỉ ghi nhận ý định thử nghiệm, không đổi routing, điểm nhân sự, Quality Gate, ngân sách hoặc production. Chưa chạy thử nghiệm A/B thực tế.

### Adaptive Model Routing — thử nghiệm A/B có kiểm soát

- Trong AI Performance Optimization → Thử nghiệm A/B & điều phối model, chọn mục model_trial đã được chủ sở hữu chấp nhận và model đối chứng khác nhà cung cấp, cả hai trong cấu hình ChatGPT/Gemini. Xác nhận tối đa 6 lượt AI (3 ca giả lập × 2 model); không gửi dữ liệu doanh nghiệp. Mỗi lượt Cron một checkpoint, AB/BA/AB, cùng SYSTEM và cấu trúc dữ liệu của Objective Planner. Hết hạn thử nghiệm sau 24 giờ; intent trước mỗi gọi; không tự gửi lại lượt gián đoạn, dừng các lượt đang chờ theo yêu cầu; giữ ngân sách và nút dừng toàn hệ thống.
- Đánh giá bằng validator Objective Planner thực tế và các điều kiện cố định (thứ tự, tiền đề, R/A/V, critical, tiêu chí), không để AI tự chấm. Ghi pass/case, model thực tế đúng ID, hash generation chống trùng, token, độ trễ và cost provider nếu có. Không coi 3 ca là đánh giá năng lực/chất lượng chuyên ngành. Chỉ đề xuất ứng viên khi đạt toàn bộ ca, đối chứng đạt ít hơn hoặc cùng đạt và đủ dữ liệu cho lợi thế >=10% token/độ trễ mà metric còn lại không kém >10%.
- Chủ sở hữu xác nhận digest, lý do và chính sách riêng dự án; đối chứng phải là model lập kế hoạch mặc định hiện tại. Chính sách chỉ dành cho Objective Planner, hết hạn sau 30 ngày kể từ thử nghiệm, mất hiệu lực nếu cấu hình/model/bằng chứng thay đổi hoặc fallback được chọn; không sửa model toàn cục, draft/review, RACI-VS/Quality Gate hoặc task đã chạy. Khôi phục về điều phối mặc định với audit; không tự kích hoạt, chưa tự rollback theo hiệu suất production, chưa thử API thật.

### Autonomous Performance Guardrails — bảo vệ điều phối đã áp dụng

- Chỉ giám sát lượt Objective Planner thực sự chọn chính sách A/B, ghi intent bền vững trước khi gọi; nếu không lưu được intent thì dùng điều phối mặc định. Ghi kết quả cấu trúc, lỗi/độ trễ, token thực tế; không lưu mục tiêu, nội dung phản hồi hoặc raw error trong nhật ký bảo vệ. Mỗi attempt một observation, không tự gửi lại lượt gián đoạn; checkpoint đang chờ ngăn lượt ứng viên mới.
- Cửa sổ 5 observation gần nhất: ngừng ngay nếu model trả về khác chính sách hoặc mất checkpoint sau 120 giây; ngừng nếu >=2 kế hoạch sai cấu trúc, >=3 lỗi/phản hồi không xác nhận hoặc >=3 phản hồi từ 20 giây. Lỗi preflight/ngân sách không quy là lỗi model; các ngưỡng bảo vệ tuyệt đối không phải bằng chứng model kém hơn hoặc suy giảm chuyên môn, token chỉ theo dõi. Không so sánh trực tiếp công việc thật với suite giả lập.
- Kiểm tra trước lượt ứng viên, sau kết quả, và Cron tối đa 10 chính sách mỗi tick (cursor); cũng ngừng chính sách hết hạn hoặc không còn đúng scope/config/evidence. Tự ngừng ghi audit, snapshot đếm và lý do, trả về điều phối mặc định cho lượt tiếp theo; không chạy lại yêu cầu, không thay đổi model toàn cục, Quality Gate hoặc nhiệm vụ đang xử lý. Chính sách đã áp dụng không được kích hoạt lại từ cùng thử nghiệm. Cần kế hoạch/thử nghiệm mới và phê duyệt riêng.
- Màn hình A/B hiện lịch sử bảo vệ; tín hiệu policy_suspended xuất hiện trong System Health và số liệu tổng hợp Performance Optimization để chủ sở hữu rà soát. Chưa triển khai production hoặc nghiệm thu API thật.

### Customer Simulation & Independent Customer Advocate

- Intelligence → Mô phỏng khách hàng & phản biện, chọn dự án. Khai báo tình huống, giả định; dữ kiện do chủ sở hữu khai báo chưa kiểm chứng và dự báo chưa kiểm chứng cần nguồn/cơ sở riêng. Không nhập dữ liệu định danh/nhạy cảm. Hai model cụ thể ChatGPT/Gemini khác nhà cung cấp, đã cấu hình; một lượt AI sau xác nhận.
- Kết quả tối đa 3 nhóm giả định, phản đối có thể gặp, phản hồi thử nghiệm, dữ kiện thiếu, cách kiểm chứng và giới hạn. Không phải khảo sát, người thật, dự báo đã hiệu chỉnh hoặc kết quả thị trường thực. Chủ sở hữu xem đầu vào/kết quả rồi xác nhận riêng lượt phản biện của model khác; digest ràng buộc đúng snapshot, model trả thực tế phải khớp, verdict chỉ tư vấn phương án kiểm chứng.
- Mỗi lượt ghi intent trước AI và audit, không tự replay khi gián đoạn, request key chống gửi trùng; tách dự án, lưu metadata/giả thuyết trong WordPress để chủ sở hữu rà soát; không tự gửi khách hàng, cập nhật knowledge, thay đổi RACI-VS hay cấu hình. Chưa nghiệm thu API thật hoặc dữ liệu khảo sát khách hàng thật.

### Đo tiến độ phát triển

`release-audit.json` liệt kê 15 nhóm nghiệm thu và 5 mốc phát triển mỗi nhóm (75 mốc ngang trọng số). Tỷ lệ là số mốc đã có implementation và kiểm thử / 75; không phản ánh khối lượng giờ làm hoặc độ sẵn sàng production. Mốc candidate phải đối chiếu kết quả CI đúng commit; bản ghi last_verified_ci là lần CI đã xác nhận khi cập nhật audit. Toàn bộ gate live vẫn BLOCKED.

### Điều phối hai bản nháp tác vụ song song (tùy chọn)

Bật trong Cài đặt điều phối AI. Worker ghép hai tác vụ đầu hàng đợi nếu cùng dự án, khác R, đã hoàn tất tiền đề và chỉ cần bản nháp văn bản dùng GPT/Gemini cụ thể. Không ghép tác vụ có công cụ, sửa mã, báo cáo sửa lỗi hoặc bàn giao nội dung/file. Mỗi payload độc lập, tối đa hai kết nối và hai lượt gọi; nếu không đủ điều kiện sử dụng luồng tuần tự. Sau khi ghi intent không tự phát lại; từng bản nháp cần bằng chứng và chủ sở hữu duyệt như trước. Hosting cần cURL multi, CA WordPress và không cấu hình proxy. CI không thay nghiệm thu API thật.

### Phân công theo chuyên môn và tải dự án

Trong AI phân rã mục tiêu, tùy chọn tối ưu phân công đối chiếu từ khóa tiêu đề/chức danh, kỹ năng và nhiệm vụ của đội dự án đã được cấp. Từ khóa phù hợp ưu tiên hơn số tác vụ đang mở; nếu tương đương xét tải hiện tại và các R đã phân trong kế hoạch. R và V của tác vụ critical luôn độc lập; không thay đổi A/C/I/S. Không có từ khóa phù hợp thì giữ đề xuất AI thay vì khẳng định năng lực. Chỉ đọc tối đa 500 tác vụ mở cùng dự án; vượt giới hạn thì bỏ tiêu chí tải. Không gửi tải hoặc hồ sơ kỹ năng sang provider để xếp hạng. Chủ sở hữu duyệt đúng kế hoạch và căn cứ; nếu hồ sơ đã đổi phải tạo kế hoạch mới. Đây là heuristic, chưa phải benchmark chuyên môn.

### Bằng chứng thực thi của nhân sự AI

Mở Nhân sự AI → Hồ sơ → Hoạt động → Bằng chứng thực thi. Phạm vi dự án được chọn (hoặc chọn Xem toàn doanh nghiệp), chỉ tác vụ objective có đúng một R, các cấp cha hoạt động. Đọc tối đa 50 bản ghi mới nhất theo ID, báo nếu còn lịch sử; payload vượt 350 KB được đánh dấu không đối soát được. Phân biệt bản nháp có log model thực tế, thiếu bản nháp AI, dừng/lỗi, kiểm định chưa đạt, đạt tiêu chí chưa nghiệm thu và nghiệm thu đúng digest. Kiểm tra lại kết quả tiêu chí từ bằng chứng chủ sở hữu cung cấp; critical phải có V độc lập đúng digest và log thực thi.

Chỉ trả metadata tác vụ/dự án, model, trạng thái, thống kê; không trả bản nháp, nội dung bằng chứng hay bàn giao. Không gọi provider, không thay đổi hồ sơ, điểm mặc định, phân công hoặc Quality Gate. Bản ghi lịch sử có thể không đầy đủ; kiểm định bằng chứng không chứng minh kết quả bên ngoài hay năng lực chuyên ngành, không suy kết luận về lỗi chuyên môn hay xếp hạng nhân sự từ mẫu khác nhau. Cần benchmark chuyên ngành riêng có kiểm soát để đánh giá năng lực.

### Bài thử chuyên môn theo nhóm chức danh

Nhân sự AI → Hồ sơ → Chuyên môn → Bài thử chuyên môn. Chủ sở hữu chọn một trong 17 bộ đề cố định giả lập DEV/EXE/CRE/CX/LEG/QA/DAT/FIN/MKT/OPS/MED/INV/ECOM/EDU/PROD/SEC/ACC (mỗi bộ 2 bài), xem nội dung trước khi xác nhận tối đa 6 lượt có phí. Chọn một model GPT và một Gemini cụ thể trong cấu hình. Đề chỉ kiểm tra một số thao tác định lượng/tuân thủ quy tắc giả lập; không đánh giá toàn diện sáng tạo, năng lực pháp lý hay kinh nghiệm chuyên ngành. Không gửi hồ sơ, kiến thức hay dữ liệu thực tế. Gắn ID và digest snapshot hồ sơ, bộ đề tại thời điểm duyệt.

Bộ đề gợi ý khớp mã nhóm chức danh đầy đủ, không suy đoán theo tiền tố. Toàn bộ vai trò trong thư viện 6 ngành có bộ đề tương ứng. Báo cáo đối soát chỉ xét tối đa 10 lượt chưa lưu trữ mới nhất, lấy lượt hoàn tất đúng mã, phạm vi, hồ sơ và digest bộ đề; chấm lại giá trị đã lưu, kiểm tra thứ tự và hash generation không trùng, đối chiếu phản biện. Phân biệt thiếu bằng chứng hiện hành, bằng chứng không nhất quán, lỗi bài thử hoặc phản biện chưa xác nhận, và đạt trên bài giả lập. Không suy ra chuyên môn yếu khi thiếu bằng chứng, không tự cấp quyền, đổi model hoặc cập nhật điểm.

Cron xử lý một lượt mỗi checkpoint: A/B bài 1, B/A bài 2, rồi B phản biện A và A phản biện B. Chấm tiêu chí bằng đối chiếu giá trị JSON đúng kiểu và đúng thứ tự; không gửi đáp án chuẩn cho model. Chỉ chuyển giá trị số nguyên hoặc mảng mã A-Z đã giới hạn sang lượt phản biện, không chuyển nội dung model tùy ý. Phản biện liệt kê trường sai, ghi riêng mức khớp với chấm máy chủ, không thay đổi kết quả chấm. Không tự xếp hạng hay thay đổi điểm, model, RACI-VS, hồ sơ. Lưu kết quả kiểm thử tổng hợp và giá trị cấu trúc giới hạn trong WordPress; không lưu nguyên văn phản hồi AI.

Mỗi yêu cầu có UUID chống trùng; chỉ một bài thử đang hoạt động mỗi nhân sự. Phiên hết hạn 24h, dừng nếu mất scope, hồ sơ, model, quyền, hoặc generation không xác nhận/trùng. Intent trước khi gọi, không tự replay lượt mất checkpoint; chủ sở hữu có thể dừng khi đang chờ. Nút dừng toàn hệ thống và giới hạn API hiện có vẫn áp dụng; CI dùng mock, chưa nghiệm thu chất lượng model thật.

### Quản lý phiên bản thương hiệu và tín hiệu mâu thuẫn

Kho kiến thức → Thư viện thương hiệu. Chủ sở hữu chọn ảnh gốc (PNG/JPEG/WebP tối đa 1 MB, tối đa 36 megapixel) đã phân loại thương hiệu trong dự án. Tạo mục hoặc thêm phiên bản với lý do và xác nhận. WordPress đọc ảnh từ Drive, kiểm tra MIME, kích thước và SHA-256; chỉ lưu tham chiếu file, metadata và lịch sử, không lưu bản sao bytes. Khôi phục phiên bản cũ tạo phiên bản mới sau khi xác minh lại ảnh gốc; nếu Drive bị sửa hoặc mất ảnh, thao tác không được kích hoạt. Tối đa 100 mục/dự án và 20 phiên bản/mục; danh sách chọn ảnh sử dụng tệp gần đây. Chưa tự chọn phiên bản thương hiệu cho mọi tác vụ hoặc lưu toàn bộ định dạng thiết kế thương hiệu.

Kho kiến thức → Rà soát mâu thuẫn. So sánh bản ghi cùng tiêu đề đã chuẩn hóa chữ hoa/thường và khoảng trắng, nhưng khác nội dung, giữa quyết định, yêu cầu, skill, bộ nhớ dự án và bộ nhớ doanh nghiệp. Chỉ bản ghi đang hoạt động, tối đa 100 mỗi nguồn, 30 nhóm tín hiệu, 10 bản ghi/nhóm, 500 ký tự/bản ghi; đánh dấu nguồn bị cắt/thiếu. Không gửi dữ liệu đến AI, không kết luận mâu thuẫn ngữ nghĩa và không tự thay đổi bản ghi đã khóa.

### Lịch tự động hóa — khôi phục an toàn sau gián đoạn

Lịch đến hạn được chọn theo hạn thực tế, không theo 100 mục mới nhất. Worker kiểm tra tối đa 20 lịch đến hạn, bỏ qua hội thoại không hoạt động/đang bận và doanh nghiệp không cho phép AI; mỗi tick chỉ đưa tối đa một lịch vào hàng đợi. Khi hosting gián đoạn, nhiều chu kỳ bị lỡ gộp thành một lượt chứ không gọi AI dồn; lịch tiếp theo trở về nhịp cũ trong tương lai. Mã yêu cầu xác định theo lịch và thời điểm để chống trùng. Tác vụ gắn phiên bản lịch; chỉnh sửa/dừng lịch sẽ ngăn checkpoint kế tiếp và không công bố kết quả nếu quyền hết hiệu lực trong lượt gọi. Lượt AI đã gửi không thể thu hồi chi phí. Tác vụ cũ chưa có pin phiên bản sẽ không tự gửi lại. Đây là lịch hội thoại, không phải DAG tổng quát hay nghiệm thu cron hosting thật.

### Vòng đời tài nguyên và lịch sử kiến thức

Kho kiến thức / Sản phẩm → Quản lý lưu trữ. Chọn tệp Drive, artifact, mục thương hiệu và trạng thái. Danh sách phân trang 50 mục, chỉ metadata; đổi trạng thái cần digest hiện tại, lý do và xác nhận. Lưu trữ chặn truy cập qua ProjifyLab và công cụ mới; không xóa tệp Drive hoặc lịch sử. Khôi phục chỉ đổi metadata, không chứng nhận bytes: khi đọc vẫn phải kiểm tra nguồn theo quy tắc hiện hành. Có thể làm các tham chiếu từng được cấp quyền hoạt động lại; không phải chức năng thu hồi vĩnh viễn. Form sửa artifact/brand cũ trước lần lưu trữ/khôi phục sẽ bị từ chối. Tài liệu Office đang tạo/ghi không được lưu trữ.

Mỗi quyết định, yêu cầu, SOP, bộ nhớ và lịch có nút Lịch sử phiên bản. Đọc 10 phiên bản mỗi trang, không gửi AI. Khôi phục nội dung quyết định/yêu cầu/SOP/bộ nhớ thành revision mới, bảo toàn phiên bản trước, giữ trạng thái hiện tại, tắt quyền chia sẻ AI, loại runtime cũ; yêu cầu khóa giữ khóa và cần phê duyệt bổ sung. Lịch tự động hóa chỉ xem lịch sử, thay đổi lịch qua trình sửa riêng. Không thay đổi audit hoặc chứng nhận chất lượng của tác vụ đã chạy.

### Tìm sâu trong tài liệu riêng Drive

Nhân sự AI → Hồ sơ → Kiến thức → Tìm sâu trong tài liệu Drive. Chủ sở hữu chọn 1–3 tham chiếu đang được cấp quyền và xác nhận đọc; máy chủ đối soát pin, phạm vi, metadata, checksum byte và checksum văn bản trích xuất trước khi trả tối đa 3 đoạn/tệp, 600 ký tự/đoạn. Tìm từ khóa không dấu, báo vị trí ký tự theo văn bản trích xuất (không phải trang gốc). Nếu phiên bản/quyền thay đổi, từ chối toàn bộ kết quả. Không gọi AI, không lưu nội dung Drive, không tự chọn nguồn cho tác vụ.

### Intelligent Setup — mẫu ngành cục bộ

Bước Tổ chức → Mẫu chức danh theo ngành: 6 mẫu khởi điểm (dịch vụ tổng hợp, nha khoa/phòng khám, bán lẻ/thương mại điện tử, giáo dục/đào tạo, phần mềm, agency). Xem chức danh, SOP, đội dự án và giả định; chọn áp dụng vào bản nháp, xác nhận nếu thay thế đề xuất đã có. Có thể chỉnh sửa, bỏ hoặc thêm chức danh/dự án trước khi xác nhận tạo doanh nghiệp. Không gửi dữ liệu tới AI, không tự kích hoạt, không xác nhận cơ cấu mẫu là dữ kiện hay chứng nhận ngành. Nha khoa chỉ đề xuất vai trò hành chính/truyền thông, không chẩn đoán hay điều trị. Lưu provenance ID/version của mẫu khởi điểm trong enterprise.

### Intelligent Setup — tài liệu nguồn

Ở bước Thông tin, chọn TXT/CSV/MD UTF-8 tối đa 128 KB hoặc DOCX/XLSX/PPTX OOXML tối đa 1 MB, xác nhận quyền đọc. WordPress kiểm tra định dạng và trích văn bản tối đa 15.000 ký tự; giới hạn giải nén/XML và từ chối macro/XXE, không chạy công thức hay mã. Tệp gốc không được lưu hoặc gửi AI bởi bước này; bản nháp lưu trích đoạn và metadata checksum nguồn (không phải xác minh tính chân thực). Tệp quá giới hạn trích xuất Office bị từ chối; luồng đọc cục bộ không hỗ trợ OCR, PDF/ảnh, biểu đồ/bố cục hay định dạng Office cũ. PDF/ảnh có luồng AI riêng bên dưới. Khi đồng ý AI phân tích, chia ngân sách tối đa 6.500 ký tự trích đoạn cho tối đa 10 nguồn, mỗi nguồn tối đa 2.000 ký tự, gắn ref S1…S10 và cờ partial. Không cắt chuỗi JSON đã tuần tự hóa; nếu toàn ngữ cảnh vượt 20.000 ký tự, yêu cầu rút gọn dữ liệu. Nguồn và giả định không phải dữ kiện đã thẩm định.

PDF/PNG/JPG/WEBP tối đa 1 MB có luồng riêng: chọn model ChatGPT/Gemini cụ thể trong Cài đặt, xác nhận quyền đọc và đồng ý gửi nguyên tệp tới OpenRouter cho đúng một lượt phiên âm có thể phát sinh phí. Kiểm tra cấu trúc PDF hoặc định dạng và kích thước ảnh, model phải hỗ trợ file/image; không dùng Auto, không fallback. Tôn trọng dừng thực thi và hạn mức hiện hành. Kết quả chỉ là phiên âm AI chưa kiểm chứng (luôn đánh dấu trích đoạn có thể thiếu), lưu SHA-256 tệp gốc và model trong nguồn; không lưu byte gốc trong nguồn hoặc gửi nguyên tệp ở bước phân tích doanh nghiệp sau đó. Kiểm tra lại nội dung trước khi duyệt; không bảo đảm OCR đầy đủ hoặc chính xác.

### Quyền RACI-VS trong hội thoại và cuộc họp
Khi chủ sở hữu bật ma trận dự án, @nhân sự và hội thoại nhanh cần quyền R; hội thoại nhóm cần R, A và V độc lập với R. Máy chủ lọc cả phân vai do model đề xuất; C/I chỉ giữ ID được cấp quyền, S vẫn dành cho chủ sở hữu. Cuộc họp cần R cho người phát biểu và A+V cho điều phối viên. Mỗi yêu cầu ghim phiên bản ma trận và danh sách nhân sự; đổi quyền/đội ngũ sẽ dừng tác vụ cũ trước lần gửi tiếp theo hoặc loại phản hồi chưa được lưu. Tác vụ gián đoạn cần tạo yêu cầu mới; không tự mở rộng quyền. Dự án chưa bật ma trận giữ chế độ phân công cũ.

### Kho tác vụ và vòng đời hiển thị
Trong Tác vụ & tự động hóa → Kho tác vụ, chọn phạm vi dự án hoặc toàn hệ thống (workflow và benchmark), lọc chưa lưu trữ/đã lưu trữ, xem chi tiết và phân trang. Chỉ lưu trữ tác vụ đã hoàn thành/đã hủy không còn kết quả bất định, hoặc GitHub workflow đã xác nhận kết thúc. Lý do, xác nhận và digest chống ghi đè phiên cũ là bắt buộc. Lưu trữ chỉ đổi cờ hiển thị, không xóa tin nhắn, kết quả, trạng thái thực thi, bằng chứng, quyền bàn giao hay thời điểm hoàn thành; không chạy lại. Tác vụ GitHub chạy lại từ bên ngoài tự hiện lại khi đồng bộ trạng thái.

### Truy xuất bản ghi lịch sử theo truy vấn
Kho metadata được lọc theo phạm vi, trạng thái hoạt động và đồng ý AI trước khi chọn ứng viên. Tìm theo tối đa 12 từ khóa ưu tiên dài, xét tiêu đề/toàn nội dung, tối đa 40 ứng viên mỗi loại/phạm vi; yêu cầu khóa được ưu tiên, kiểm định độ phủ độc lập vẫn bắt buộc. Xếp hạng cuối kiểm tra từ khóa và phiên bản; bản ghi không khóa dài được trích đoạn nguyên văn tối đa 2.000 ký tự quanh từ khóa, kèm vị trí/độ dài. Không tăng số lượt gọi OpenRouter; embedding vẫn chỉ dùng tập ứng viên giới hạn. Đây không phải vector index toàn bộ Google Drive hoặc toàn bộ dữ liệu lưu trữ.
