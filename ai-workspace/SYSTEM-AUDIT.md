# ProjifyLab — System Audit

**Phát hành v1.0.0: BLOCKED.** Báo cáo rà soát hiện tại không phải chứng nhận toàn bộ chức năng. Baseline CI đã xác minh: `7e22f1072214e9b98777da5fdf59206931fd3295`, [run 47635121405](https://github.com/capt4780/projifylab/actions/runs/47635121405). Các thay đổi sau baseline cần CI riêng. Kết quả provider giả lập không phải nghiệm thu live.

| Mã | Phần đã có | Còn thiếu |
|---|---|---|
| PLA-001 | Phạm vi, owner, khôi phục đối tượng cha và giữ bản ghi con | Vòng đời tác vụ và mọi kiểu đối tượng |
| PLA-002 | Wizard, nháp, nguồn được phép, duyệt trước kích hoạt | Thư viện chức danh đa ngành thẩm định; phân tích bằng API thật; nguồn tài liệu mở rộng |
| PLA-003 | UUID, mã bất biến, profile tám tab, Evolution hồ sơ; phân công theo hồ sơ và tải dự án (CI #79); lịch sử bằng chứng thực thi (CI #80); ứng viên bộ đề giả lập theo chức danh, chấm máy chủ và phản biện chéo | Quyền, quan hệ, kiến thức riêng và benchmark chuyên môn |
| PLA-004 | Chat, @agent, tiến trình checkpoint | Họp, file đính kèm vào ngữ cảnh và phê duyệt trong chat |
| PLA-005 | Benchmark JSON, chọn model dựa bằng chứng, đối chứng và kiểm định song song cURL multi (CI 47279866286 đạt); ứng viên họp song song tối đa 2 lượt cùng vòng | Song song các tác vụ khác, benchmark chuyên ngành và API thật |
| PLA-006 | Bộ nhớ doanh nghiệp/dự án, embedding, checkpoint Drive, đọc archive theo đoạn, giải phóng bản sao có xác nhận và restore | Đủ tầng phạm vi, Drive primary toàn bộ bộ nhớ, backup/restore thật, retrieval lịch sử dài hạn vào AI |
| PLA-007 | Version, requirement lock, kiểm soát đủ ngữ cảnh khóa, brand raster gốc | Executable skill, mâu thuẫn, thư viện brand phiên bản đầy đủ |
| PLA-008 | Queue, RACI-VS tác vụ objective, owner signoff, Cloud queue, backoff; ứng viên điều phối song song hai bản nháp cùng dự án | DAG tích hợp mọi tool, concurrency và tải thực tế, tự động hóa toàn diện |
| PLA-009 | Drive/Office/SVG, mã nhiều file, ZIP, preview tĩnh, nhập GitHub SHA/blob, Actions evidence, commit/nhánh sandbox tĩnh có duyệt; Media Studio ảnh cục bộ, timeline và WebM; timeline Drive có phiên bản với tham chiếu brand checksum (CI 47494731915); video/ảnh, nhạc và MP4 native (chờ CI) | Build runner tổng quát, artifact bytes, IDE, Media Drive cho video/nhạc và nghiệm thu codec, canvas kéo thả và API thật |
| PLA-010 | Mô hình quỹ, nguồn và giả định | Customer simulation và independent customer advocate |
| PLA-011 | Rà soát metadata theo Cron, tín hiệu E1/E2, đề xuất và phản biện E3 theo yêu cầu, E4 apply/rollback digest | Tiến hóa chuyên môn tự động, ủy nhiệm E3, toàn bộ các tầng và API thật |
| PLA-012 | CI candidate SHA/digest, duyệt staging, phục hồi fixture, R&D 3 token CSS có checkpoint và nhánh riêng | Agent lập trình tổng quát, API thật, staging preview/deploy/rollback Production |
| PLA-013 | Queue giới hạn, trang dữ liệu, CI PHP 128MB | Đo tải hosting yếu, routing capability/quota đầy đủ |
| PLA-014 | Owner, nonce, tenant, consent, vault, budget, audit, backup rehearsal | Audit bảo mật độc lập, khôi phục site thật, kiểm định dữ liệu nhạy cảm |
| PLA-UI | Chromium responsive 6 viewport sáng/tối, luồng Evolution và objective | Safari/iOS, bàn phím thật, zoom/safe area trên thiết bị thật |

## Kiểm soát phát hành

Manifest CI ghi mã nguồn, checksum, trạng thái chỉ dành cho CI và trạng thái nghiệm thu còn mở. Không có lệnh phát hành production. Quy trình kiểm tra ranh giới repository so sánh toàn bộ cây Git với baseline main đã duyệt; chỉ cho phép thay đổi trong ai-workspace và workflow AI Workspace. Không đưa API key, dữ liệu thật hoặc backup lên repo public. 

Lượt audit này bổ sung kiểm soát yêu cầu khóa: nếu yêu cầu không có đủ trong ngữ cảnh AI hoặc thay đổi giữa các checkpoint, không được báo ai_review_pass. Không mở rộng quyền chia sẻ hay gửi yêu cầu riêng tư. 

Các blocker live: OpenRouter, Google OAuth/Workspace, GitHub App staging, staging deployment/rollback, kiểm định bảo mật và hiệu năng. Xem [release-audit.json](release-audit.json). Tiếp tục phát triển các mục còn thiếu, không gắn tag v1.0.0 chỉ vì CI đạt.
