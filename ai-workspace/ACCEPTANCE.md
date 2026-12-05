# ProjifyLab AI Workspace — hợp đồng phát triển v1.0

Trạng thái: yêu cầu nghiệm thu, KHÔNG phải chứng nhận đã hoàn thành.
Tên hiển thị: ProjifyLab. PLA chỉ dùng trong mã kỹ thuật và mã nhân sự.

## Ranh giới repository
- Repository hiện chứa Utilities Android và WordPress System/Utilities. Không sửa, xóa hoặc thay thế các thành phần đó, không chạy workflow build Utilities.
- Mã AI Workspace nằm tại ai-workspace/wp-content/themes/projifylab/ và ai-workspace/wp-content/plugins/projifylab-core/.
- Làm việc trên nhánh projifylab-ai-workspace. Không merge main hoặc phát hành Utilities.
- Nguồn khởi điểm: ProjifyLab-wp-content-v0.2.0.zip đã được tạo trước đây. Phải import và đọc mã thật, không tái tạo placeholder. Chưa được import khi tài liệu này được tạo.
- Repo public: không commit API key, OAuth secret/token, private key, database, dữ liệu hội thoại, doanh nghiệp, backup hoặc keystore.

## Kiến trúc bắt buộc
Một WordPress hosting tài nguyên thấp, một theme, một core plugin modular, một chủ sở hữu. Không PC/VPS/runtime tự quản bắt buộc. WP giữ định danh, quyền, chỉ mục, hàng đợi bền vững, trạng thái, khóa giao dịch, cache ngắn hạn, audit và kết nối; Google Drive giữ file và nội dung bộ nhớ dài hạn; Google Docs/Sheets/Slides phục vụ sản phẩm văn phòng; OpenRouter cung cấp model và hosted tools khi API/model hỗ trợ; GitHub App/Actions dành cho phát triển phần mềm, không dùng runner làm máy chủ đa năng. Không giả định dịch vụ có năng lực chưa được kiểm chứng. Có adapter capability, timeout, backoff, quota, budget, cancellation, checkpoint, idempotency và đối soát request không rõ trạng thái. Cron thật + webhook xác thực; không giữ PHP chạy hàng phút chờ công việc.

## Chức năng phải có và điều kiện đạt
Mỗi mục cần implementation thật, kiểm thử, bằng chứng; UI không có backend hoặc mô tả AI không tính là đạt.
1. Account → Enterprise → Project → Conversation → Task. Một tài khoản nhiều doanh nghiệp độc lập. Không trộn dữ liệu. Tạo/sửa/lưu trữ/xóa mềm/khôi phục, không cascade phá hủy tài nguyên dùng chung.
2. Intelligent Setup: wizard/chat câu hỏi thích ứng, gợi ý trả lời, tiếp nhận website/tài liệu có quyền, phân biệt dữ liệu thật và giả định, lưu nháp; phân tích cơ cấu tổ chức toàn diện đúng ngành, thư viện chức danh đa ngành, đề xuất dự án thêm/sửa/bỏ/chọn, tối ưu nhân sự dự án; phê duyệt trước kích hoạt.
3. AI Workforce: mã PLA-DEV01 dạng code + UUID bất biến; không tên riêng, không ngày khởi tạo trên profile. Profile 8 tab Tổng quan, Chuyên môn, Nhiệm vụ, Model AI, Công cụ, Kiến thức, Quyền hạn, Hoạt động. Nhân sự thực tế là liên kết tham chiếu tùy chọn, mặc định AI-only; không tạo user thật. Danh tính độc lập model, không nhân bản nhân sự khi phân dự án. Khởi tạo và cập nhật hồ sơ, JD, SOP, kỹ năng, quyền và quan hệ.
4. Chat-first: tự điều phối câu hỏi đơn giản/chuyên gia/nghiên cứu/phản biện/họp/giao việc; hỏi thêm dữ liệu khi cần, có @agent, file, kết quả, phê duyệt và lịch sử; streaming hoặc tiến trình thật nếu hosting hỗ trợ, hiển thị lỗi minh bạch.
5. Adaptive AI: model catalog, capability, benchmark có dữ liệu kiểm chứng, chọn một/nhiều model tuần tự/song song/đối chứng/fallback theo task, log exact model ID và usage, cost, latency. Trung lập, phản biện tối đa, chuyên môn/performance 10/10 là mục tiêu backend, không phải điểm tự cấp; không hạ chuẩn vì hosting yếu.
6. Unified Context: bộ nhớ global/account/enterprise/project/conversation/task/agent, retrieval từ khóa + semantic khi khả dụng, phân quyền từng truy vấn, trích nguồn, version, ưu tiên quyết định còn hiệu lực; lưu nội dung dài hạn Drive, cache/tóm tắt cục bộ có TTL và giới hạn; đồng bộ có kiểm chứng, không mất dữ liệu khi Drive offline. Quy trình migration từ MySQL và restore được kiểm thử.
7. Knowledge/Skill/Brand: tài liệu, nguồn và phiên bản, SOP, executable skills có test, tài nguyên thương hiệu, phân phạm vi; decision ledger và requirement lock, phát hiện mâu thuẫn, khóa được kiểm định bằng điều kiện khách quan khi có thể; không sửa yêu cầu đã duyệt âm thầm.
8. Execution: task DAG, RACI-VS (R>=1, A=1, V độc lập khi quan trọng, C/I/S theo nhu cầu hoặc N/A), quality gate có tiêu chí cứng, kiểm thử thật, sửa có giới hạn, không tự tuyên bố thành công; agent/tool routing, logs, task queue, automation lịch, checkpoint/recovery, giới hạn chi phí và concurrency, pause/cancel. Tác vụ thiếu quyền/công cụ phải báo blocker.
9. Artifact Workspace: phiên bản, so sánh/khôi phục/nhánh, lưu Drive, preview an toàn, tải sản phẩm thật; Document/Spreadsheet/Presentation, Developer (code + isolated preview/build/test), Design (SVG editable layers, ảnh thật giữ nguyên, lấy brand assets), Media (timeline/edit/render khi backend hỗ trợ). Không giả vờ có output bằng tên file; kiểm tra file mở được. Cloud execution qua dịch vụ có quyền và điều khoản phù hợp.
10. Simulation: dữ liệu thật/giả định/dự báo tách biệt, mô hình tính toán có thể kiểm chứng, khách hàng mô phỏng không phải nghiên cứu thực. Customer advocate/QA độc lập khi phù hợp.
11. Intelligence: Model Hub, Benchmark, Workforce Evolution, Knowledge Evolution, System Evolution, System Health, Usage & Costs. Tự phát hiện thiếu chuyên môn/công cụ, lỗi, điểm nghẽn, kiến thức cũ, mâu thuẫn; đề xuất cải tiến có bằng chứng. Evolution versioned, source, authority, rollback; không tự nâng quyền, ngân sách hoặc sửa quy chuẩn lõi. Cập nhật có phân cấp phê duyệt.
12. Self-Development: phát hiện lỗi/nhu cầu → nghiên cứu → spec/mockup → branch riêng → lập trình → test độc lập → staging preview → hồ sơ trực quan trước/sau, tác động, rủi ro, chi phí, bằng chứng → chủ sở hữu duyệt chính xác SHA/phạm vi → release artifact bất biến có checksum → backup/migration → triển khai → smoke test → rollback độc lập. Không tự merge/deploy khi chưa duyệt; thay đổi SHA cần duyệt lại. Release/recovery phải hoạt động ngay cả khi core lỗi; kiểm thử restore DB và code. Chặn thực thi khi thiếu staging, quyền hoặc backup.
13. Adaptive Infrastructure: routing WP/OpenRouter/GitHub/Google theo capability, quota, tài nguyên; không fallback trái điều khoản; lưu file lớn từ xa, UI lazy load, không tải toàn bộ bộ nhớ/nhân sự.
14. Security: owner authorization + object scope cho REST, nonce, CSRF/XSS/SSRF/SQL injection, secret vault mã hóa, least privilege, prompt injection/untrusted content, sandbox isolation, upload validation, audit, budget guard, emergency stop, backup/restore, không gửi dữ liệu nhạy cảm sang AI nếu chưa được phép.

## UI
8 khu vực chính: Chat, Enterprises (dự án trực thuộc), AI Workforce, Knowledge, Artifacts, Tasks & Automation, Intelligence, Settings. Login single owner, PWA. Phong cách Grok chat-first, logo não nguyên mẫu đen/trắng/xám, blue accent, không gradient toàn UI. Sidebar desktop/tablet, mobile bottom nav/drawer, composer bo tròn, profile/artifact panel không rời chat. Light/Dark/System. Không dùng tên PLA thay ProjifyLab.
Kiểm thử 320x640, 360x800, 390x844, 768x1024, 1024x768, 1440x900; nội dung tiếng Việt dài, URL/mã dài, bàn phím mobile, safe area, zoom 200%, tab keyboard, touch target, modal, icon, margin/padding, không chồng đè/cắt/overflow ngang ngoài vùng chủ đích. Đừng dùng fixed width làm hỏng responsive.

## Definition of Done
- Mỗi chức năng trên có mã thực thi, test đơn vị/tích hợp/E2E, traceability ID, kết quả thực, không placeholder hay trạng thái giả.
- CI lint PHP/JS, WordPress sạch với DB thực, migration nâng cấp, auth/tenant tests, mock lỗi API/quota/retry, UI automation light/dark, kiểm thử bảo mật, performance với hosting yếu.
- Live smoke test trên staging với OpenRouter, Google và GitHub thật do chủ sở hữu cấp quyền, chi phí giới hạn. Không có API key thì đánh dấu BLOCKED, không đánh dấu pass.
- Kiểm thử end-to-end tự phát triển và phục hồi trên staging; không tự deploy production.
- Chỉ gắn v1.0.0 và phát hành khi tất cả điều kiện đạt, có bằng chứng gắn đúng commit. Không gửi bản trung gian cho người dùng như bộ hoàn chỉnh.
- ZIP cuối gồm đúng 1 theme + 1 plugin, hướng dẫn setup và báo cáo kiểm thử; không đụng APK/Utilities, không có secret.

### PLA-004 — Cuộc họp đa nhân sự AI

- Mở từ chat; chọn 2–3 người phát biểu, một điều phối viên riêng và hai model OpenAI/Gemini khác nhà cung cấp.
- Xem yêu cầu khóa và xác nhận chia sẻ; khóa thiếu hoặc riêng tư sẽ chặn cuộc họp. Không gửi lịch sử chat hoặc hồ sơ khác.
- Hai vòng có checkpoint (ý kiến độc lập, phản biện), sau đó tổng hợp. Tối đa 5–7 lượt; không tự gọi lại khi gián đoạn.
- Biên bản cuối xuất hiện trong chat; ghi nhận hoặc bác bỏ bằng digest và lý do của chủ sở hữu. Không tự tạo tác vụ hoặc thực thi kết luận.
- Kiểm thử mock provider và Chromium; chưa nghiệm thu API thật hoặc hosting production.

### PLA-004 — Đính kèm tệp đã xác minh và quyết định ngay trong chat

- Hỗ trợ hai tệp UTF-8/lượt chat, tối đa 16 KB/tệp: TXT/CSV đã tải lên Drive, sản phẩm văn bản MD/TXT/CSV/JSON. Hiển thị toàn bộ văn bản, SHA-256 và yêu cầu đồng ý từng tệp. PDF, Office, ảnh chưa hỗ trợ trích xuất.
- Lưu tham chiếu và checksum vào task thay vì nội dung file. Xác minh phạm vi, quyền, phiên bản và toàn bộ byte trên Drive ở mỗi checkpoint; không gửi AI nếu lỗi hoặc nếu ngữ cảnh quá giới hạn; không tự rút gọn.
- Phản hồi lưu ID tin nhắn và digest gắn kết quả kiểm định. Chủ sở hữu ghi nhận/bác bỏ bằng lý do, kiểm tra đúng nội dung hiện tại; không biến ghi nhận thành nghiệm thu hoặc thực thi.
- Kế hoạch, biên bản cuộc họp và tác vụ chờ duyệt có lối vào các luồng phê duyệt tương ứng ngay trong chat. Mock provider, WordPress/MariaDB và Chromium; chưa nghiệm thu API thật.

### PLA-004 — Mở rộng tệp Office, PDF và hình ảnh
- DOCX/XLSX/PPTX tải lên tối đa 1 MB; đọc ZIP/XML tại WordPress (extension zip/dom), không chạy macro/công thức/liên kết ngoài, giới hạn 512 entry/8 MB tổng giải nén/16 KB văn bản. Xem trước văn bản trích xuất và xác nhận cả hash tệp gốc lẫn hash văn bản. Không cam kết tái hiện bố cục, biểu đồ, nội dung hình ảnh, tên sheet hoặc thứ tự presentation phức tạp.
- PDF/PNG/JPEG/WebP tối đa 1 MB/tệp: xem ảnh hoặc tải PDF đúng bytes đã xác minh, xác nhận gửi nguyên tệp; chỉ model OpenAI/Google cụ thể thông qua OpenRouter khi catalog công bố input modality phù hợp; PDF yêu cầu parser native, không tự bật OCR. Các bước review có tệp gốc dùng tuần tự thay vì transport song song chỉ hỗ trợ văn bản. Tệp không được lưu lại trong task.
- Kiểm thử fixture OOXML/ảnh/PDF và mock catalog/payload; chưa xác nhận chất lượng giải thích hay khả năng thực tế của model trên staging.
