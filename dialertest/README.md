# TT Thử gọi và ghi âm

App thử làm **app Điện thoại mặc định**, tự vẽ giao diện cuộc gọi (nghe, từ chối, cúp máy, tắt mic, loa ngoài) và thử ghi tiếng cuộc gọi bằng nhiều nguồn âm thanh để xem máy Samsung có cho phép không.

## Tạo file APK
- **GitHub:** đẩy thư mục này lên một repo mới › tab Actions › "Build test APK" › tải `TT-Thu-goi-ghi-am-apk`. Nếu bước build báo lỗi, gửi nguyên nội dung lỗi để sửa.
- **Android Studio:** File › Open › chọn thư mục này › Build › Build APK(s).

## Thử trên Samsung (nên dùng máy thử, không dùng máy đang chạy việc thật)
1. Cài APK, mở app, cấp các quyền khi được hỏi.
2. Bấm **Đặt làm app Điện thoại mặc định** › chọn app này.
3. Mục 2: chọn một cách ghi. Bắt đầu với **VOICE_CALL**.
4. Gọi cho một số của bạn (gọi bằng một điện thoại khác để nghe và nói hai chiều). Nói vài câu cả hai bên, rồi cúp máy.
5. Mục 4 hiện kết quả từng nguồn. Bấm **Nghe lại**, kiểm tra có đủ tiếng mình và tiếng bên kia không.
6. Lặp lại với **UPLINK + DOWNLINK**, rồi các cách dùng micro (bật loa ngoài).
7. Bấm **Sao chép nhật ký** và gửi lại.

## Trả lại app Điện thoại gốc
Bấm **Trả lại app Điện thoại gốc** (hoặc vào Cài đặt › Ứng dụng › Ứng dụng mặc định › Ứng dụng Điện thoại) › chọn Điện thoại của Samsung. Ghi âm sẵn của Samsung hoạt động lại ngay.

## Lưu ý
- Khi app này là app mặc định, mọi cuộc gọi đến và đi đều qua giao diện của app. Đây là bản thử, nên chưa dùng cho điện thoại đang nhận cuộc gọi thật của phòng khám.
- Ghi âm cuộc gọi cần báo trước cho người nghe theo quy định.
