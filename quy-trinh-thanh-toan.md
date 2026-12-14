# Quy trình thanh toán

> Tài liệu tổng hợp: phương thức thanh toán đã chốt, các tình huống xấu và cách giải quyết, và task cho từng giai đoạn.
> Các mục đánh dấu **(cần xác nhận)** là giả định chung, cần đối chiếu với hệ thống và hợp đồng thực tế.

---

## 1. Phương thức thanh toán đã chốt

| # | Phương thức | Hình thức | Cách xác nhận thanh toán | Ghi chú |
|---|---|---|---|---|
| 1 | Chuyển khoản ngân hàng | Khách quét mã VietQR hoặc chuyển tay theo thông tin tài khoản | Nhận thông báo biến động số dư **tự động**, đối chiếu số tiền và nội dung chuyển khoản (kiểm tra sao kê thủ công khi có sự cố) | Bắt buộc có nội dung chuyển khoản chứa mã đơn hàng |
| 2 | MoMo | Chuyển hướng sang ứng dụng/cổng MoMo | Cổng trả kết quả về hệ thống (callback/IPN) | Cần xác thực chữ ký của callback |
| 3 | ZaloPay | Chuyển hướng sang ứng dụng/cổng ZaloPay | Cổng trả kết quả về hệ thống (callback) | Cần xác thực chữ ký của callback |

**Nguyên tắc chung cho cả ba phương thức**

- Mỗi đơn hàng có **một mã đơn duy nhất** và **một mã giao dịch thanh toán** gắn với đơn đó.
- Trạng thái đơn chỉ chuyển sang "Đã thanh toán" khi hệ thống **đã xác nhận từ nguồn đáng tin cậy** (callback có chữ ký hợp lệ, hoặc biến động số dư khớp). Không dựa vào việc khách nói đã thanh toán hay ảnh chụp màn hình.
- Số tiền xác nhận phải **khớp chính xác** số tiền đơn hàng.
- Mọi giao dịch đều được **lưu log** (thời điểm, số tiền, mã giao dịch, kết quả) để đối soát và khiếu nại.
- Thời hạn thanh toán mỗi đơn: **15 phút** cho cả ba phương thức. Quá hạn thì đơn hết hiệu lực.
- Phí giao dịch MoMo, ZaloPay do **chủ thể kinh doanh (chủ tài khoản nhận tiền)** chịu.

---

## 2. Luồng thanh toán tổng quát

```
Chọn phương thức → Tạo giao dịch → Khách thanh toán → Xác nhận kết quả
→ Cập nhật đơn hàng → Thông báo khách → Đối soát cuối ngày → (Hoàn tiền nếu có)
```

### 2.1. Chuyển khoản ngân hàng
1. Hệ thống tạo đơn và sinh nội dung chuyển khoản (có mã đơn) cùng mã VietQR.
2. Khách chuyển tiền.
3. Hệ thống nhận thông báo biến động số dư (hoặc nhân viên kiểm tra sao kê).
4. Đối chiếu **số tiền + nội dung chuyển khoản** với đơn.
5. Khớp thì đánh dấu đã thanh toán; không khớp thì chuyển sang xử lý ngoại lệ (mục 3).

### 2.2. MoMo và ZaloPay
1. Hệ thống tạo đơn, gọi cổng thanh toán để tạo giao dịch và nhận link/mã thanh toán.
2. Khách thanh toán trong ứng dụng.
3. Cổng gửi kết quả về hệ thống (callback). Khách cũng được chuyển hướng về trang kết quả.
4. Hệ thống **xác thực chữ ký**, kiểm tra số tiền và mã đơn, rồi cập nhật trạng thái.
5. Nếu không nhận được callback, hệ thống chủ động **truy vấn trạng thái giao dịch** từ cổng.

> Trang kết quả hiển thị cho khách chỉ để thông báo. **Trạng thái chính thức** phải lấy từ callback hoặc truy vấn trạng thái.

---

## 3. Các tình huống xấu và cách giải quyết

### 3.1. Chuyển khoản ngân hàng

| Tình huống | Dấu hiệu | Cách giải quyết | Phòng ngừa |
|---|---|---|---|
| Khách chuyển **thiếu tiền** | Số tiền nhận nhỏ hơn giá trị đơn | Giữ đơn ở trạng thái chờ, liên hệ khách để chuyển bù phần thiếu hoặc hoàn lại và tạo giao dịch mới | Hiển thị rõ số tiền cần chuyển, dùng QR điền sẵn số tiền |
| Khách chuyển **thừa tiền** | Số tiền nhận lớn hơn giá trị đơn | Xác nhận đơn, hoàn phần thừa cho khách trong thời hạn quy định | Dùng QR điền sẵn số tiền |
| Chuyển khoản **sai hoặc thiếu nội dung** | Có tiền về nhưng không khớp được mã đơn | Đối soát thủ công theo số tiền, thời điểm, tên người chuyển; xác nhận với khách rồi gắn vào đơn; nếu không xác định được thì hoàn tiền | Nhắc khách giữ nguyên nội dung, ưu tiên quét QR |
| Chuyển khoản **sau hạn** thanh toán | Tiền về khi đơn đã hết hạn/hủy | Nếu còn hàng thì khôi phục đơn sau khi khách đồng ý; nếu không thì hoàn tiền | Hiển thị thời hạn rõ ràng, nhắc trước khi hết hạn |
| **Một khoản chuyển cho nhiều đơn** hoặc ngược lại | Một giao dịch khớp nhiều đơn | Tách và phân bổ thủ công, ghi chú lại, xác nhận với khách | Khuyến khích mỗi đơn một lần chuyển |
| Chậm nhận thông báo biến động số dư | Khách báo đã chuyển nhưng hệ thống chưa thấy | Kiểm tra sao kê ngân hàng; có tiền thì xác nhận thủ công | Có quy trình kiểm tra sao kê định kỳ |

### 3.2. MoMo và ZaloPay

| Tình huống | Dấu hiệu | Cách giải quyết | Phòng ngừa |
|---|---|---|---|
| **Khách bị trừ tiền nhưng đơn chưa được xác nhận** | Khách báo đã trả, hệ thống chưa có callback | Truy vấn trạng thái giao dịch từ cổng; thành công thì cập nhật đơn; chưa rõ thì chuyển cho bộ phận đối soát liên hệ cổng thanh toán | Tự động truy vấn trạng thái cho giao dịch treo sau một khoảng thời gian |
| **Callback bị gửi trùng** | Cùng một giao dịch nhận nhiều callback | Chỉ xử lý lần đầu, các lần sau trả về phản hồi thành công mà không cập nhật lại | Thiết kế xử lý **idempotent** theo mã giao dịch |
| **Callback giả mạo** | Chữ ký sai hoặc không khớp dữ liệu | Từ chối xử lý, ghi log, cảnh báo cho đội kỹ thuật | Luôn xác thực chữ ký và kiểm tra lại số tiền, mã đơn |
| Khách **hủy hoặc đóng ứng dụng** giữa chừng | Giao dịch ở trạng thái chờ | Giữ đơn đến hết hạn; cho khách thanh toán lại hoặc đổi phương thức | Có nút thanh toán lại, tự hủy đơn khi quá hạn |
| Khách **thanh toán hai lần** cho một đơn | Có hai giao dịch thành công cùng mã đơn | Giữ một giao dịch, hoàn giao dịch còn lại | Khóa đơn đã thanh toán, không cho tạo giao dịch mới |
| **Giao dịch thất bại** (số dư không đủ, vượt hạn mức, lỗi mạng) | Cổng trả mã lỗi | Hiển thị lý do dễ hiểu, gợi ý thử lại hoặc đổi phương thức | Hiển thị phương thức thay thế ngay trên trang kết quả |
| **Cổng thanh toán bảo trì hoặc lỗi** | Không tạo được giao dịch, timeout liên tục | Tạm ẩn hoặc cảnh báo phương thức đó, hướng khách sang phương thức khác | Theo dõi tỷ lệ lỗi, có cảnh báo tự động |
| **Timeout khi gọi cổng** | Không biết giao dịch đã được tạo chưa | Không tạo giao dịch mới ngay; truy vấn trạng thái bằng mã giao dịch trước | Dùng mã giao dịch ổn định để truy vấn lại |

### 3.3. Tình huống chung

| Tình huống | Cách giải quyết |
|---|---|
| Khách yêu cầu **hoàn tiền** (hủy đơn, hết hàng, trả hàng) | Hoàn về đúng phương thức khách đã dùng, ghi nhận lý do và người duyệt, hoàn xong trong vòng **7 ngày**, thông báo thời gian dự kiến nhận tiền |
| Hoàn tiền **thất bại** | Kiểm tra lỗi từ cổng/ngân hàng, xác minh lại thông tin tài khoản với khách, thử lại hoặc hoàn bằng chuyển khoản thủ công |
| **Khiếu nại** của khách về thanh toán | Tra cứu log theo mã đơn, đối chiếu với sao kê hoặc báo cáo của cổng, phản hồi khách trong vòng **24 giờ** |
| **Lệch đối soát** cuối ngày | Liệt kê giao dịch lệch, phân loại nguyên nhân (thiếu, thừa, trùng, chưa ghi nhận), xử lý từng loại và ghi lại kết quả |
| Nghi ngờ **gian lận** | Tạm giữ đơn, kiểm tra thông tin, báo bộ phận phụ trách, không xử lý giao hàng khi chưa xác minh |

---

## 4. Task cho từng giai đoạn

> Cột "Phụ trách" là gợi ý vai trò, bạn điều chỉnh theo nhân sự thực tế.

### Giai đoạn 1: Chuẩn bị và thiết kế

| Task | Phụ trách | Trạng thái |
|---|---|---|
| Chốt danh sách phương thức (chuyển khoản, MoMo, ZaloPay) | Quản lý dự án | ☐ |
| Chốt thời hạn thanh toán, hạn mức và chính sách hoàn tiền | Quản lý dự án, Kế toán | ☐ |
| Đăng ký tài khoản doanh nghiệp/merchant với MoMo và ZaloPay | Kế toán, Quản lý dự án | ☐ |
| Chuẩn bị tài khoản ngân hàng nhận tiền và cách nhận thông báo biến động số dư | Kế toán | ☐ |
| Thiết kế luồng thanh toán và các trạng thái đơn/giao dịch | Phân tích nghiệp vụ, Dev | ☐ |
| Thiết kế quy tắc đặt mã đơn và nội dung chuyển khoản | Phân tích nghiệp vụ | ☐ |

### Giai đoạn 2: Phát triển và tích hợp

| Task | Phụ trách | Trạng thái |
|---|---|---|
| Xây dựng trang chọn phương thức thanh toán | Dev frontend | ☑ (mở chuyển khoản) |
| Tích hợp tạo QR và hiển thị thông tin chuyển khoản | Dev | ☑ |
| Tích hợp cổng MoMo (tạo giao dịch, callback, truy vấn trạng thái) | Dev backend | ☐ |
| Tích hợp cổng ZaloPay (tạo giao dịch, callback, truy vấn trạng thái) | Dev backend | ☐ |
| Xử lý xác thực chữ ký, kiểm tra số tiền và mã đơn | Dev backend | ☑ |
| Xử lý idempotent cho callback trùng | Dev backend | ☑ |
| Tự động truy vấn trạng thái cho giao dịch treo | Dev backend | ☐ (client polling + đối soát) |
| Ghi log toàn bộ giao dịch | Dev backend | ☑ (`credit_payment_logs`) |
| Xây dựng chức năng hoàn tiền và trang quản trị giao dịch | Dev | ☐ (API admin có, chưa có UI) |

### Giai đoạn 3: Kiểm thử

| Task | Phụ trách | Trạng thái |
|---|---|---|
| Kiểm thử luồng thành công của từng phương thức | QA | ☐ |
| Kiểm thử các tình huống xấu ở mục 3 (thiếu/thừa tiền, callback trùng, callback sai chữ ký, timeout, hủy giữa chừng) | QA, Dev | ☐ |
| Kiểm thử trên môi trường thử (sandbox) của MoMo và ZaloPay | QA | ☐ |
| Kiểm thử đối soát và hoàn tiền | QA, Kế toán | ☐ |
| Kiểm tra bảo mật: không lưu thông tin nhạy cảm, khóa bí mật không lộ ra phía client | Dev, Bảo mật | ☐ |

### Giai đoạn 4: Triển khai

| Task | Phụ trách | Trạng thái |
|---|---|---|
| Chuyển cấu hình sang môi trường thật (khóa, địa chỉ callback) | Dev, DevOps | ☐ |
| Thực hiện giao dịch thật với số tiền nhỏ cho từng phương thức | QA, Kế toán | ☐ |
| Thiết lập cảnh báo lỗi thanh toán và giao dịch treo | DevOps | ☐ |
| Đào tạo nhân viên xử lý ngoại lệ và hoàn tiền | Quản lý dự án | ☐ |
| Chuẩn bị nội dung hướng dẫn thanh toán cho khách | Vận hành, CSKH | ☐ |

### Giai đoạn 5: Vận hành và đối soát

| Task | Phụ trách | Tần suất |
|---|---|---|
| Đối soát giao dịch hệ thống với sao kê ngân hàng và báo cáo MoMo/ZaloPay | Kế toán | Hằng ngày |
| Xử lý giao dịch treo, thiếu, thừa, lệch | Kế toán, CSKH | Hằng ngày |
| Xử lý yêu cầu hoàn tiền và khiếu nại | CSKH, Kế toán | Khi phát sinh |
| Theo dõi tỷ lệ thanh toán thành công và lỗi theo từng phương thức | Dev, Quản lý dự án | Hằng tuần |
| Tổng hợp báo cáo thanh toán và hoàn tiền | Kế toán | Hằng tháng |
| Rà soát và cập nhật quy trình, xử lý các tình huống mới | Quản lý dự án | Hằng quý |

---

## 5. Đã chốt và điểm cần xác nhận thêm

**Đã chốt**
- Thời hạn thanh toán: 15 phút cho cả ba phương thức.
- Phí giao dịch MoMo, ZaloPay: chủ thể kinh doanh (chủ tài khoản nhận tiền) chịu.
- Thông báo biến động số dư của chuyển khoản: nhận tự động.
- Thời hạn hoàn tiền: 7 ngày.
- Thời hạn phản hồi khiếu nại: 24 giờ.

**Cần xác nhận**
- Người chịu trách nhiệm cụ thể cho từng task ở mục 4 (tạm chưa phân công).
