# Khảo sát xác thực số điện thoại qua OTP

Ngày khảo sát: 14/12/2026. Giá/giới hạn thay đổi theo nhà cung cấp; kiểm tra lại trước khi triển khai.

## Kết luận

Không có phương án gửi SMS OTP miễn phí vô điều kiện, ổn định cho môi trường production. Firebase Phone Auth có 10 SMS đầu tiên mỗi ngày không tính phí, nhưng yêu cầu dự án dùng gói Blaze (có billing account); tại Việt Nam, SMS vượt mức miễn phí hiện được niêm yết là 0,13 USD/tin. Vì vậy, chỉ có thể xem đây là miễn phí ở lưu lượng rất thấp, không phải miễn phí không giới hạn.

reCAPTCHA chỉ giúp hạn chế bot/lạm dụng yêu cầu gửi mã; riêng CAPTCHA không chứng minh người dùng đang sở hữu số điện thoại. Phải gửi mã đến số đó và xác nhận mã hợp lệ.

## Các lựa chọn

### Firebase Authentication Phone Auth

- Firebase ghi rõ Phone Auth không khả dụng trên Spark và tính phí theo SMS ở Blaze; giới hạn hiện tại là 3.000 SMS/ngày cho Firebase Authentication, cùng giới hạn chống lạm dụng theo IP/số điện thoại. [Firebase pricing](https://firebase.google.com/pricing), [Firebase Auth limits](https://firebase.google.com/docs/auth/limits)
- Bảng Identity Platform nêu 10 SMS đầu tiên mỗi ngày không tính phí; giá Việt Nam (VN) đang là 0,13 USD mỗi SMS sau mức đó. [Identity Platform pricing](https://cloud.google.com/identity-platform/pricing#for-phone-authentication-and-multi-factor-authentication)
- Luồng Web cần cấu hình reCAPTCHA, yêu cầu Firebase gửi SMS, rồi xác nhận OTP. Firebase yêu cầu thiết lập chính sách vùng SMS và cho biết số điện thoại được gửi/lưu bởi Google phục vụ chống spam/lạm dụng. [Phone Auth for Web](https://firebase.google.com/docs/auth/web/phone-auth)
- Phù hợp để thử nghiệm hoặc ứng dụng nhỏ nếu chấp nhận gắn billing account, hạn mức miễn phí hằng ngày và rủi ro phát sinh phí. Không nên coi quota miễn phí là đảm bảo chi phí bằng 0.

### Twilio Verify

- Phí Verify niêm yết là 0,05 USD cho mỗi lượt xác minh thành công, cộng phí kênh gửi. SMS outbound tới Việt Nam được niêm yết 0,2852 USD/tin; có thể có phụ phí nhà mạng. [Twilio Verify pricing](https://www.twilio.com/en-us/verify/pricing), [Twilio SMS pricing for Vietnam](https://www.twilio.com/en-us/sms/pricing/vn)
- Có thể dùng trial để thử API, nhưng không phải phương án miễn phí dài hạn cho xác thực thật.

## CAPTCHA và OTP khác nhau

- CAPTCHA/reCAPTCHA đánh giá hoặc chặn yêu cầu có dấu hiệu tự động; nó không chứng minh người dùng kiểm soát SIM.
- OTP SMS chứng minh người dùng nhận được mã gửi tới số đó. Số chỉ nên được đánh dấu đã xác thực sau khi backend/provider xác minh mã thành công.
- Số điện thoại có thể được chuyển giao giữa người dùng; Firebase cũng cảnh báo phone-only authentication kém an toàn hơn một số phương thức khác. Với hồ sơ hiện tại, nên dùng OTP để xác thực số liên hệ, không thay thế đăng nhập email/mật khẩu.

## Đề xuất cho dự án

Nếu chấp nhận Firebase và có billing account, có thể tích hợp Firebase Phone Auth cho bước gửi/xác nhận OTP, sau đó backend cần xác minh bằng chứng xác thực từ Firebase trước khi ghi nhận số đã xác thực. Cần có giới hạn gửi mã, thời gian chờ gửi lại và theo dõi chi phí. Nếu yêu cầu bắt buộc là miễn phí tuyệt đối trong production, nên hoãn OTP SMS; có thể giữ số điện thoại chưa xác thực hoặc cân nhắc xác minh qua email (không chứng minh quyền sở hữu số điện thoại).

Chưa tích hợp nhà cung cấp SMS trong thay đổi này.
