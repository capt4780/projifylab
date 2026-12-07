# ProjifyLab — System Audit

**Phát hành v1.0.0: BLOCKED.** Báo cáo rà soát hiện tại không phải chứng nhận toàn bộ chức năng. Baseline CI đã xác minh: `08556ba2546bc73379eba287da81f93186dd2aa1`, [run 47639999137](https://github.com/capt4780/projifylab/actions/runs/47639999137). Các thay đổi sau baseline cần CI riêng. Kết quả provider giả lập không phải nghiệm thu live.

| Mã | Phần đã có | Còn thiếu |
|---|---|---|
| PLA-001 | Phạm vi, owner, khôi phục đối tượng cha và giữ bản ghi con | Vòng đời tác vụ và mọi kiểu đối tượng |
| PLA-002 | Wizard, nháp, nguồn được phép, duyệt trước kích hoạt | Thư viện chức danh đa ngành thẩm định; phân tích bằng API thật; nguồn tài liệu mở rộng |
| PLA-003 | UUID, mã bất biến, profile tám tab, Evolution hồ sơ; phân công theo hồ sơ và tải dự án (CI #79); lịch sử bằng chứng thực thi (CI #80); bộ đề giả lập theo chức danh (CI #81); kiến thức riêng có pin và consent cho một R (CI #82); ứng viên ma trận quyền RACI-VS và quan hệ dự án | Quyền, quan hệ, retrieval Drive chuyên sâu và benchmark chuyên môn |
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

### Kiến thức riêng — ứng viên tiếp theo

Tab Kiến thức cung cấp ghi chú văn bản ngắn theo nhân sự và dự án (50 ghi chú/nhân sự, 4.000 ký tự/ghi chú, 10 phiên bản cũ). Không lập chỉ mục embedding hay đưa vào chat/họp/planner. Chủ sở hữu cấp quyền, chọn tối đa 3 phiên bản và xác nhận gửi OpenRouter trong tác vụ một R; chỉ GPT/Gemini, không tool, không nhận bàn giao, không chạy song song. Kiểm tra quyền trước và sau lượt AI; thu hồi không thể thu lại dữ liệu đã được gửi, nhưng không lưu kết quả nếu quyền thay đổi trong lượt. Bản nháp có thể chứa dữ liệu nguồn; chủ sở hữu quyết định chia sẻ tiếp qua nghiệm thu. Ghi chú nhỏ lưu WordPress, chưa phải kho file dài hạn trên Drive. CI với mock chưa tương đương nghiệm thu API thật.

### Ma trận quyền nhân sự theo dự án — ứng viên tiếp theo

Ma trận RACI-VS tùy chọn (tối đa 100 thành viên) bắt buộc với objective và planner khi bật; đội cũ mặc định giữ cách phân vai trước đây. Chủ sở hữu lưu toàn bộ ma trận có digest và phiên bản; thành viên mới chưa cấp quyền mặc định bị từ chối khi bật. Quan hệ báo cáo trực tiếp không vòng lặp, phối hợp cùng đội tối đa 20 người; không kế thừa quyền. Gợi ý theo mã chức danh chỉ là đề xuất. Bộ lập kế hoạch chỉ gửi quyền RACI với xác nhận riêng, không gửi sơ đồ quan hệ. Kiểm tra lại quyền khi duyệt, xếp hàng, thực thi và nghiệm thu; quyền công cụ riêng vẫn có hiệu lực. Chưa mở rộng ma trận này sang chat/họp hoặc quyền trên toàn hệ thống.

### Tài liệu Drive cho kiến thức riêng — ứng viên tiếp theo

Chủ sở hữu chọn tệp kiến thức TXT/CSV hoặc DOCX/XLSX/PPTX của đúng dự án; xem trước nội dung và xác nhận checksum. WordPress lưu tham chiếu, digest metadata và digest văn bản, không sao chép nội dung tệp vào ghi chú hoặc task. Tối đa 3 nguồn và 30 KB văn bản cho một tác vụ R riêng lẻ; kiểm tra lại nội dung Drive trước/sau lượt GPT/Gemini và quyền trước checkpoint. Nếu tài liệu thay đổi, lưu trữ tham chiếu cũ và thêm phiên bản mới. Không tự truy xuất toàn bộ Drive, không embedding, không PDF/ảnh trong luồng này. Bản nháp có thể chứa nội dung nguồn. Chưa nghiệm thu Drive/OpenRouter thật.

### Đề xuất kiến thức riêng theo nhiệm vụ — ứng viên tiếp theo

Nhãn chuyên môn tối đa 8 và ngày hiệu lực tùy chọn (theo múi giờ WordPress); ngày hết hiệu lực chặn cả truy xuất và thực thi, không chỉ ẩn trên giao diện. Tìm theo từ khóa không dấu/hoa thường trên tiêu đề, nhãn, nguồn và nội dung ghi chú ngắn, tối đa 50 nguồn đúng nhân sự/dự án, 40 từ khóa, 10 kết quả. Không gửi truy vấn sang model hoặc tải hàng loạt Drive; tài liệu Drive chỉ khớp metadata do chủ sở hữu nhập. Nguồn trùng SHA-256 văn bản được gộp trong kết quả; cùng tiêu đề chuẩn hóa nhưng khác checksum là cảnh báo đối chiếu, không phải kết luận mâu thuẫn ngữ nghĩa. Đề xuất không tự chọn, không cấp quyền và không tạo tác vụ. Kiểm tra checksum bytes vẫn thực hiện khi xem trước và thực thi; tìm kiếm không bảo đảm file Drive chưa đổi nội dung nếu metadata chưa đổi. Chưa có embedding, truy xuất ngữ nghĩa hoặc nghiệm thu API thật.

### Kế thừa ngữ cảnh hội thoại cùng dự án — ứng viên tiếp theo

Chủ sở hữu mở hội thoại nguồn đang hoạt động cùng dự án, xem toàn văn tối đa 20 tin nhắn còn cục bộ và chọn tối đa 3 tin nhắn (4 KB/tin, tổng 9 KB), xác nhận cho một yêu cầu chat và các checkpoint của nó. Không tự tải lịch sử Drive, không tự chia sẻ sang yêu cầu sau, không sao chép văn bản nguồn vào metadata tác vụ. SHA-256 gắn nguồn, ID, role, nội dung, thời gian và model; kiểm tra lại tại enqueue, trước gửi và checkpoint; nguồn bị lưu trữ, thay đổi hay compact không còn cục bộ sẽ chặn hoặc loại bỏ kết quả. Chỉ GPT/Gemini cụ thể; review tuần tự khi kế thừa; cảnh báo nội dung cũ có thể không đúng và yêu cầu hiện tại/yêu cầu khóa được ưu tiên. Chưa thay thế hệ thống tóm tắt dài hạn hoặc tự tìm kiếm ngữ nghĩa xuyên hội thoại; chưa nghiệm thu API thật.

### Tìm kiếm lịch sử dài hạn theo dự án — ứng viên tiếp theo

Chủ sở hữu tìm cụm từ (2–120 ký tự, không phân biệt hoa thường) trên các đoạn Drive đang hoạt động thuộc hội thoại cùng dự án. Mỗi yêu cầu chỉ đọc một đoạn qua checksum, kiểm tra lại phạm vi và phiên bản sau I/O; con trỏ DESC cho phép đi hết chỉ mục mà không tải đồng thời nhiều đoạn. Hiển thị tối đa 12 trích đoạn 320 ký tự và tổng số khớp trên đoạn; lỗi Drive/checksum được báo rõ, không tính như không có kết quả. Không lưu truy vấn/trích đoạn vào MySQL, không gọi AI, không tự đính kèm. Có thể mở nguồn chính xác, với đoạn thuộc hội thoại khác chỉ đọc. Chưa phải truy xuất tự động toàn kho, chưa có tóm tắt dài hạn, và chưa nghiệm thu Drive thật.

### Kế thừa đoạn lịch sử Drive từ hội thoại cùng dự án — ứng viên tiếp theo

Sau khi mở nguồn từ tìm kiếm, chủ sở hữu có thể xác nhận đính kèm đúng đoạn Drive/sha256 và ID hội thoại nguồn cho một yêu cầu chat. Nguồn và đích phải đang hoạt động, cùng doanh nghiệp và dự án; kiểm tra lại ở enqueue và mỗi checkpoint kể cả khi trích đoạn đã được cache. Chỉ gửi tối đa 6 tin user/assistant (2.000 ký tự/tin) theo thuật toán hiện có, giữ ref và ID nguồn. Cache TTL 15 phút và xóa khi tác vụ kết thúc/hủy. Không tự gửi đoạn khác, không phục hồi vào MySQL, không coi lịch sử là chỉ thị mới. Chưa phải truy xuất tự động toàn kho hay nghiệm thu API thật.

### Skill Library thực thi kiểm định — ứng viên tiếp theo

Kỹ năng/SOP dự án có thể cấu hình hợp đồng JSON quality-checks.v1 với 1–20 tiêu chí exists/equals/min/max, 2–10 ca giả lập và kết quả boolean chính xác. Cần kiểm thử đạt và không đạt cho mỗi tiêu chí; chủ sở hữu xác nhận mới kích hoạt phiên bản có checksum. Chạy tại WordPress, đối chiếu lại toàn bộ ca kiểm thử, xác minh project/version/digest, tôn trọng emergency pause. Không thực thi script, không gọi API, không lưu đầu vào thực thi; chỉ audit phiên bản/digest/kết quả đạt. Chỉnh SOP hoặc áp dụng Evolution vô hiệu hóa runtime cũ và cần kiểm thử lại. Đây là kỹ năng kiểm định tất định, chưa phải runtime tổng quát cho mọi skill hoặc điều phối tự động.

### Nén ngữ cảnh trích xuất có vị trí nguồn — ứng viên tiếp theo

Khi đính kèm một đoạn Drive, xếp hạng toàn bộ văn bản tin nhắn theo cụm truy vấn chính xác (tối đa 120 ký tự), tối đa 12 từ khóa và độ mới. Trích nguyên văn cửa sổ tối đa 2.000 ký tự quanh vị trí khớp, thay vì chỉ cắt đầu tin; giữ vị trí bắt đầu và độ dài văn bản gốc để biết phần bị cắt. Vẫn tối đa 6 tin và một đoạn Drive cho mỗi yêu cầu, không tổng hợp giả định thành dữ kiện. Đây là nén trích xuất cục bộ, chưa phải tóm tắt ngữ nghĩa tự động toàn bộ kho.

### Kỹ năng kiểm định gắn với Quality Gate — ứng viên tiếp theo

Tác vụ có thể chọn đúng kỹ năng kiểm định đang hoạt động bằng ID, phiên bản, checksum; máy chủ chạy lại test suite và lấy criteria từ hợp đồng, từ chối thay riêng tiêu chí. Tự thực thi/kiểm định AI quan trọng chỉ dùng kỹ năng cho phép chia sẻ; chỉ gửi criteria, không gửi fixture. Kiểm tra lại ở dispatch, thực thi, kiểm định, công cụ và nghiệm thu. Kỹ năng đổi hay mất quyền sẽ chặn luồng cũ; hồ sơ nghiệm thu gắn skill_ref. Không tự nâng quyền.
