# Utilities

Một app Android duy nhất (điện thoại, tablet, PC, TV, máy chiếu) cùng phần quản lý trên WordPress.

## Cấu trúc

| Thư mục | Nội dung |
|---|---|
| `android/` | App **Utilities** (Kotlin, Android 5.0+, package `com.projifylab.apps.utilities`). Tiện ích: Kho APK, Quản lý file, Trình duyệt, Gởi & nhận file, Dọn dẹp. |
| `wp-content/themes/projifylab-theme/` | **ProjifyLab Theme** – trang chủ là ảnh nền phủ kín màn hình (ngang/dọc). |
| `wp-content/plugins/projifylab-system/` | **ProjifyLab System** – mục *Projifylab System* trong wp-admin: System, Website (ảnh nền, tự chuyển WebP). |
| `wp-content/plugins/projifylab-utilities/` | **Utilities** – menu *Utilities*: cập nhật APK, Kho APK, tiện ích, trang ghim trình duyệt. App đọc dữ liệu tại `https://projifylab.com/apps/utilities`. |

## Build APK

Mỗi lần đẩy code lên `main`, GitHub Actions tự build và phát hành tại **Releases › utilities-latest**:
`Utilities.apk` và `wp-content.zip`. Ghi chú phát hành có sẵn versionCode, dung lượng và SHA-256 để nhập vào wp-admin.

### Khoá ký (bắt buộc để cập nhật đè được)

Vào **Settings › Secrets and variables › Actions** của repo, thêm 4 secret:

| Tên | Giá trị |
|---|---|
| `PL_KEYSTORE_BASE64` | Nội dung file keystore dạng base64 |
| `PL_KEYSTORE_PASSWORD` | Mật khẩu keystore |
| `PL_KEY_ALIAS` | Alias của khoá |
| `PL_KEY_PASSWORD` | Mật khẩu khoá |

Không bao giờ đưa file keystore lên repo. Mất keystore thì máy đã cài sẽ không cập nhật được nữa.
