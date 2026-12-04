# ProjifyLab · Bằng chứng nghiệm thu v1.0.0

**Trạng thái phát hành · Chưa đạt.** Các kết quả dưới đây áp dụng cho thay đổi trên nhánh `projifylab-ai-workspace` và bản nền `b01dea3`. Phiên bản của plugin và theme tiếp tục là 0.2.0. Chưa tạo tag hoặc ZIP phát hành.

## Tiến trình tổng thể

| Bước | Trạng thái | Bằng chứng hoặc điều kiện để đi tiếp |
| --- | --- | --- |
| 1. Đọc đặc tả và xác lập bản nền | Đã xong | Đọc toàn bộ mã trong `ai-workspace`, dùng bản nền v0.2.0 trên nhánh AI Workspace. |
| 2. Hoàn thiện tính năng | Đang thực hiện | Hàng đợi, phân quyền, phiên bản và khôi phục dữ liệu đã có kiểm thử. Lượt này bổ sung truy xuất ngữ nghĩa theo dự án, chỉnh lớp SVG và chèn ảnh thương hiệu gốc. Xem các phần còn mở ở bảng đối chiếu. |
| 3. Kiểm thử tích hợp và CI | Chạy theo từng thay đổi | Bộ test dùng WordPress và MariaDB thật, Chromium và phản hồi có kiểm soát cho API cloud. Chạy kiểm thử song song với bước 2. |
| 4. Nghiệm thu staging | Đang bị chặn | Cần quyền thử nghiệm OpenRouter, Google Workspace và GitHub App do chủ sở hữu cấp. Cần hoàn thiện và thử luồng phát hành, backup và rollback trên staging. |
| 5. Phát hành v1.0.0 | Chờ nghiệm thu | Tag và ZIP cần bằng chứng đầy đủ gắn đúng SHA được duyệt. |

## Kết quả kiểm thử

- PHP 8.4.27, WordPress 7.1.5, MariaDB 11.4 cục bộ và giới hạn PHP 128 MB. Đạt 9 kiểm tra đơn vị và 80 kiểm tra tích hợp. Dùng phản hồi giả lập có kiểm soát cho OpenRouter, Drive và GitHub. Kiểm thử sử dụng database riêng và dữ liệu tổng hợp. [Đơn vị](tests/unit.php) · [Tích hợp](tests/integration.php)
- Migration từ commit `b01dea3` trên bộ bảng MariaDB có tiền tố riêng. Bản ghi chat cũ còn nguyên, mã nhân sự cũ được giữ và có UUID ổn định, chỉ mục chống ghi trùng được tạo. [Kiểm thử migration](tests/migration.php)
- Chromium 156 trên WordPress đang chạy. Đạt 12 tổ hợp viewport và chế độ sáng/tối ở 320×640, 360×800, 390×844, 768×1024, 1024×768 và 1440×900. Kiểm tra các luồng Chat, Workforce, hộp thoại thiết lập, nội dung dài, lưu và tắt model embedding, chỉnh lớp SVG và chèn ảnh thương hiệu. Kiểm tra reflow tương đương 200%, phím Tab, Escape, kích thước nút gửi, chế độ màu theo hệ thống và danh sách tài nguyên mà PWA có thể cache. [Kiểm thử trình duyệt](tests/browser.cjs)
- PHP lint, Node syntax check, Python compile và `git diff --check` đạt. Workflow CI chỉ chạy trên nhánh AI Workspace. [Workflow](../.github/workflows/ai-workspace-ci.yml)

## Đối chiếu với ACCEPTANCE.md

Mã `PLA-001` đến `PLA-014` tương ứng với 14 mục chức năng trong hợp đồng. Một kiểm tra đạt xác nhận hành vi cụ thể trong cột giữa. Cột phải là điều kiện còn mở.

| Mã | Có mã và bằng chứng cục bộ | Điều kiện còn mở |
| --- | --- | --- |
| PLA-001 | Owner duy nhất, phạm vi dữ liệu theo cây, từ chối gán nhân sự sai doanh nghiệp, giữ bản ghi con khi lưu trữ và khôi phục cha | Vòng đời đầy đủ cho từng loại tác vụ |
| PLA-002 | Lưu nháp trên server, phê duyệt trước kích hoạt, khai báo giả định, tiếp nhận nguồn HTTPS và tài liệu TXT có xác nhận | Thư viện chức danh đa ngành đã thẩm định, định dạng tài liệu khác và kiểm thử phân tích tổ chức bằng model thật |
| PLA-003 | Hồ sơ tám tab, tạo và sửa hồ sơ, UUID và mã bất biến, không tạo tài khoản cho nhân sự AI, hỗ trợ bản ghi cũ | Toàn bộ quyền, kiến thức và quan hệ chuyên môn theo từng nhân sự |
| PLA-004 | Chat phân phạm vi, @agent, tiến trình theo checkpoint Cron và lỗi rõ ràng | Điều phối họp, tệp đính kèm vào ngữ cảnh và phê duyệt đầy đủ trong chat |
| PLA-005 | Benchmark đối chiếu kết quả JSON khách quan, log model ID, token, chi phí nếu API trả và độ trễ, chuyển model có giới hạn với lỗi cấu hình xác định | Số liệu model thật, thực thi song song và đối chứng chọn model theo dữ liệu benchmark |
| PLA-006 | Tìm theo từ khóa và ngữ nghĩa trong dự án, lọc quyền trước khi gửi embedding và khi dùng kết quả, trích dẫn phiên bản và nguồn, ưu tiên yêu cầu khóa, cache vector có TTL. Đồng bộ từng đoạn Drive có checksum và khôi phục bản ghi MariaDB | Mở rộng các tầng phạm vi global/account/enterprise/conversation/task/agent, kiểm chứng semantic và restore với dịch vụ thật, hoàn thiện sử dụng Drive cho toàn bộ bộ nhớ dài hạn |
| PLA-007 | Phiên bản quyết định/yêu cầu/kỹ năng/bộ nhớ, kiểm tra revision, khóa yêu cầu có lý do và quyền phê duyệt, ảnh thương hiệu theo phạm vi dự án | Phát hiện mâu thuẫn thực nghiệm, phiên bản thư viện thương hiệu và kỹ năng thực thi với bộ test đầy đủ |
| PLA-008 | Hàng đợi bền vững, khóa giao dịch, chống trùng, hủy, backoff, đối soát lỗi không rõ kết quả, DAG liên kết tác vụ có trước, R/A/V, cổng kiểm định JSON, webhook ký HMAC | Luồng C/I/S đầy đủ, kiểm định độc lập cho tác vụ quan trọng, giới hạn concurrency và lịch công việc ở tải staging |
| PLA-009 | Phiên bản text/JSON/HTML/SVG/CSV có checksum, so sánh, tải byte gốc, tạo nhánh có nguồn, đặt tên/sắp xếp/ẩn-hiện lớp SVG, chèn ảnh thương hiệu giữ nguyên byte và preview sandbox | Office thật, lập trình/build/preview cô lập và biên tập/render Media |
| PLA-010 | Công thức quỹ có kết quả số, yêu cầu nguồn cho dữ kiện và dự báo | Khách hàng mô phỏng và QA/customer advocate độc lập |
| PLA-011 | Benchmark, heartbeat Cron, nhật ký sử dụng và duyệt đúng nội dung đề xuất | Phát hiện chủ động và rollback đầy đủ cho Workforce, Knowledge và System Evolution |
| PLA-012 | Workflow phát triển giới hạn đúng CI trên nhánh AI Workspace; chặn workflow Utilities; đối soát GitHub theo run ID | Chuỗi tự phát triển, staging preview, duyệt đúng SHA phát hành, backup code/DB, deploy, smoke test và rollback độc lập khi core lỗi |
| PLA-013 | Đọc dữ liệu theo doanh nghiệp/dự án, phân trang nhân sự, chunk hội thoại có giới hạn, chạy test ở 128 MB | Đo tải dài trên hosting tài nguyên thấp và routing hạ tầng theo capability/quota |
| PLA-014 | Owner, nonce, phạm vi, consent trên doanh nghiệp và bản ghi, chặn loopback, chữ ký webhook, tải tệp có giới hạn, trần khóa OpenRouter tùy chọn | Kiểm định bảo mật độc lập, backup/restore toàn site và rà soát dữ liệu nhạy cảm thực tế |
| PLA-UI | Hộp thoại bàn phím, chế độ màu, sáu viewport và PWA cache ảnh công khai | Safari/iOS, bàn phím mobile thật, safe area và zoom trình duyệt thật |

## Điều kiện phát hành bị chặn

Smoke test staging cần quyền OpenRouter, Google Drive/Workspace và GitHub App do chủ sở hữu cấp, cùng ngân sách và staging đã cấu hình. Chưa có các điều kiện đó trong môi trường này. Drive restore đã được thử trên database thật với phản hồi Drive giả lập; khôi phục toàn bộ mã nguồn và database trong chu kỳ phát hành staging vẫn còn mở.
