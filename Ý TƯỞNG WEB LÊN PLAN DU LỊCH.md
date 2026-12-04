# Ý TƯỞNG WEB LÊN PLAN DU LỊCH

## 1. USER STORY

### A. Quản lý tài khoản và nhóm

- US-01 Là người dùng, tôi muốn đăng ký và đăng nhập để lưu và quản lý các plan của mình.
- US-02 Là trưởng nhóm, tôi muốn tạo một nhóm chuyến đi và mời thành viên tham gia bằng mã mời để mọi người cùng xem plan.
- US-03 Là người đi du lịch, tôi muốn xin tham gia nhóm bằng mã mời và được trưởng nhóm duyệt để xem plan và bảng chi phí.

### B. Plan mẫu (tham khảo cộng đồng)

- US-04 Là người đi du lịch, tôi muốn tìm kiếm và lọc plan mẫu theo địa điểm, mức giá, số ngày để tham khảo cho chuyến đi của mình.
- US-05 Là người đi du lịch, tôi muốn xem chi tiết một plan mẫu (địa điểm, giá cả, hành trình, quãng đường, đánh giá) để quyết định có tham khảo hay không.
- US-06 Là người đi du lịch, tôi muốn sao chép một plan mẫu thành plan riêng của nhóm mình để chỉnh sửa lại cho phù hợp.

### C. Tạo và quản lý plan

- US-07 Là trưởng nhóm, tôi muốn tạo một plan mới gồm nhiều route, mỗi route có các mục: di chuyển, nơi ở, ăn uống, cà phê, vui chơi, mua sắm.
- US-08 Là trưởng nhóm, tôi muốn thêm, sửa, xóa địa điểm trong từng mục của route để điều chỉnh lịch trình.
- US-09 Là trưởng nhóm, tôi muốn đặt chế độ private hoặc public cho plan. Plan private chỉ thành viên xem đầy đủ; người có mã mời chỉ xem phần xem trước.
- US-10 Là người đi du lịch, tôi muốn xem plan mà trưởng nhóm đã lập để biết lịch trình chuyến đi.
- US-11 Là người đi du lịch, tôi muốn xem đánh giá của người khác về từng địa điểm trong route để cân nhắc trước khi trưởng nhóm chốt lịch trình.
- US-12 Là người đi du lịch, tôi muốn đánh giá (rating và bình luận) địa điểm sau khi trải nghiệm. Plan mẫu không có rating, chỉ có thích, lưu, bình luận, chia sẻ.

### D. Chi phí

- US-13 Là trưởng nhóm, tôi muốn xem bảng chi phí tự động tổng hợp từ plan (chi phí dự tính) để báo giá cho cả nhóm.
- US-14 \[Premium\] Là trưởng nhóm, tôi muốn cập nhật chi phí thực tế sau khi phát sinh để bảng chi phí phản ánh đúng số tiền.
- US-15 \[Premium\] Là trưởng nhóm, tôi muốn chia đều hoặc tùy chỉnh chi phí cho từng thành viên để biết mỗi người cần đóng bao nhiêu.
- US-16 \[Premium\] Là trưởng nhóm, tôi muốn đánh dấu thành viên nào đã đóng tiền để theo dõi công nợ trong nhóm.
- US-17 \[Premium\] Là người đi du lịch, tôi muốn xem số tiền mình cần đóng và đã đóng để chủ động chuẩn bị.

### E. Tính năng tự động

- US-18 \[Premium\] Là trưởng nhóm, tôi muốn hệ thống tự tính quãng đường và thời gian di chuyển để sắp xếp lịch trình hợp lý. Ý tưởng: chọn một địa điểm làm mốc trong route, các địa điểm còn lại được tự động tính quãng đường và thời gian từ mốc đó.

### F. Mini game

- US-19 Là người đi du lịch, tôi muốn xem gợi ý trò chơi phù hợp với số lượng thành viên trong nhóm để giải trí trong lúc di chuyển hoặc nghỉ ngơi.

### G. Premium theo lượt tạo plan

- US-20 Là người dùng, tôi muốn mua lượt tạo plan Premium theo gói 1, 10 hoặc 20 lượt để tạo plan Premium khi cần.
- US-21 Là người dùng, tôi muốn xem số lượt còn lại, lịch sử mua và lịch sử dùng lượt để biết mình còn bao nhiêu lượt và đã dùng cho plan nào.
- US-22 Là trưởng nhóm, tôi muốn chọn Premium khi tạo plan (tốn 1 lượt) để dùng tính năng quãng đường và theo dõi chi phí.
- US-23 Là trưởng nhóm, tôi muốn nâng cấp plan Standard đang có lên Premium (tốn 1 lượt) mà không phải tạo lại plan, để giữ nguyên route, thành viên và dữ liệu đã nhập.

### H. Tích hợp AI

- US-24 \[AI\] Là người dùng, tôi muốn nhập điểm đến, số ngày, số người, ngân sách, sở thích để AI tạo một plan nháp gồm địa điểm thật, thứ tự và chi phí dự tính, rồi tôi sửa và lưu thành plan Standard.
- US-25 \[AI\] Là trưởng nhóm, tôi muốn hỏi trợ lý AI ngay trong plan (thêm quán gần một điểm, bớt lịch trình một ngày, đổi sang phương án rẻ hơn) và chỉ áp dụng đề xuất khi tôi xác nhận.
- US-26 \[AI\] Là trưởng nhóm, tôi muốn xem số lượt AI còn lại trong ngày và trong plan để biết khi nào cần nâng cấp hoặc chờ sang ngày mới.
- US-27 \[AI, giai đoạn sau\] Là người đi du lịch, tôi muốn xem bản tóm tắt đánh giá của một địa điểm do AI viết để đọc nhanh hơn.

## 2. MÔ HÌNH THU PHÍ

Mô hình gồm gói miễn phí, lượt tạo plan Premium và các nguồn thu khác. Quyền lợi Premium gắn với plan, không gắn với tài khoản.

### Miễn phí

- Đăng ký, tạo plan Standard không giới hạn số lượng, route, địa điểm, chi phí dự tính, xem plan mẫu, mini game.
- Dùng thử AI với hạn mức nhỏ (xem tab Tích hợp AI).

### Plan Premium theo lượt

Người dùng mua lượt tạo plan Premium. Mỗi lượt dùng để tạo mới một plan Premium hoặc nâng cấp một plan Standard lên Premium. Plan Premium dùng vĩnh viễn, không hết hạn.

- Gói 1, 10 và 20 lượt. Mỗi lượt khoảng 5.000–10.000đ (chốt sau), mua nhiều thì giá mỗi lượt giảm thêm. Ví dụ minh họa: 1 lượt 10.000đ, 10 lượt 80.000đ, 20 lượt 140.000đ.
- Lượt không hết hạn, không chuyển nhượng, không hoàn lại. Ngoại lệ: lỗi hệ thống, giao dịch bị hoàn tiền, hoặc plan Premium bị quản trị viên ẩn (hoàn 1 lượt).

### Quyền lợi plan Premium

- Tự động tính quãng đường và thời gian từ điểm mốc đến các điểm trong route. Người ngoài, kể cả Khách, cũng xem được số liệu này ở plan Premium public.
- Xem chi phí thực tế và bảng chi phí của từng thành viên cùng trạng thái đóng tiền (trưởng nhóm cập nhật, thành viên xem).
- Trợ lý AI trong plan với hạn mức cao hơn plan Standard.
- Thành viên không cần mua gì: mọi thành viên của plan Premium đều hưởng quyền lợi của plan.

### Hạn mức AI

- Tạo plan nháp bằng AI: 3 lần mỗi ngày, tối đa khoảng 20 lần mỗi tháng, áp dụng cho mọi người dùng.
- Trợ lý trong plan Standard: 5 tin nhắn mỗi plan.
- Trợ lý trong plan Premium: 40 tin nhắn mỗi plan, tối đa 15 tin mỗi ngày.
- Chỉ trưởng nhóm dùng trợ lý AI. Hạn mức dùng chung cho cả plan, không nhân theo số thành viên. Hết hạn mức thì hệ thống báo rõ.

### Nguồn thu khác

- Affiliate link (đặt phòng, vé, di chuyển, sản phẩm mini game) hiển thị cho mọi người, kể cả Khách.
- Quảng cáo ở trang mini game và trang khám phá plan mẫu. Không hiển thị ở màn tạo hoặc sửa plan, bảng chi phí, trang mua lượt và thanh toán.

## 3. CÁC DIAGRAM

Lucidchart: <https://lucid.app/lucidchart/131bcae2-6b20-4bdf-a9a7-e8302959c524/edit>

### A. USE CASE DIAGRAM

#### 1. Quy ước chung

##### 1.1. Actor

| Actor           | Loại           | Mô tả                                                                                                                              |
| --------------- | -------------- | ---------------------------------------------------------------------------------------------------------------------------------- |
| Khách           | Người          | Chưa đăng nhập. Chỉ xem và tìm kiếm nội dung công khai                                                                             |
| Người dùng      | Người          | Đã đăng nhập. Kế thừa toàn bộ quyền của Khách                                                                                      |
| Trưởng nhóm     | Người          | Người tạo plan, quản lý plan đó. Kế thừa Người dùng. Không được rời plan (muốn bỏ thì xóa plan) và không có chức năng chuyển quyền |
| Thành viên      | Người          | Người đã được duyệt vào plan. Kế thừa Người dùng                                                                                   |
| Quản trị viên   | Người          | Kiểm duyệt nội dung, xử lý báo cáo, quản lý affiliate và mini game                                                                 |
| Google          | Hệ thống ngoài | Xác thực đăng nhập                                                                                                                 |
| Facebook        | Hệ thống ngoài | Xác thực đăng nhập                                                                                                                 |
| Dịch vụ Email   | Hệ thống ngoài | Gửi mã xác thực đăng ký và đặt lại mật khẩu                                                                                        |
| Google Maps     | Hệ thống ngoài | Tìm địa điểm, lấy thông tin địa điểm, tính quãng đường và thời gian, hiển thị bản đồ                                               |
| Cổng thanh toán | Hệ thống ngoài | Xử lý thanh toán mua lượt tạo plan Premium và trả kết quả giao dịch                                                                |

Quan hệ kế thừa: Người dùng kế thừa Khách. Trưởng nhóm và Thành viên kế thừa Người dùng. Trưởng nhóm không kế thừa Thành viên vì Trưởng nhóm không được rời plan.

##### 1.3. Điểm đã chốt

- Thành viên của plan Premium xem được chi phí của **tất cả** thành viên trong plan (không chỉ dòng của mình).
- Quản trị viên xem, thêm, sửa, xóa **mini game** và các **affiliate liên quan đến mini game**.
- Dữ liệu địa điểm lấy từ Google Maps. Không ai thêm hay sửa nội dung địa điểm thủ công.
- Premium gắn với **plan**, không gắn với tài khoản. Người dùng mua lượt; tạo plan Premium hoặc nâng cấp plan tốn 1 lượt.
- Người ngoài (kể cả Khách) xem được quãng đường và thời gian của plan Premium public.
- Plan Premium bị quản trị viên ẩn thì trưởng nhóm được hoàn 1 lượt.
- Trưởng nhóm không được rời plan và không có chuyển quyền.

#### 2. Diagram 1: Tổng quan

**Mục đích:** toàn cảnh hệ thống, ai làm được gì ở mức nhóm chức năng.

**Actor:** 10 actor (Khách, Người dùng, Trưởng nhóm, Thành viên, Quản trị viên, Google, Facebook, Dịch vụ Email, Google Maps, Cổng thanh toán).

| Actor            | Use case                                                                                                                                                                                                                    |
| ---------------- | --------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| Khách            | Xem plan mẫu, tìm kiếm và lọc plan, đọc bình luận, chia sẻ plan, xem và lọc gợi ý mini game                                                                                                                                 |
| Người dùng       | Đăng nhập, thích plan, lưu plan, bình luận plan, đánh giá địa điểm (kèm ảnh), xin tham gia plan, mua lượt tạo plan Premium, xem thông báo, báo cáo nội dung vi phạm ()                                                      |
| Trưởng nhóm      | Quản lý route, quản lý địa điểm trong route, nâng cấp plan lên Premium, chỉnh sửa chi phí, duyệt hoặc từ chối yêu cầu tham gia, xóa thành viên, xóa bình luận của plan, xóa plan, đổi chế độ công khai hoặc riêng tư        |
| Thành viên       | Xem plan, xem chi phí của tất cả thành viên, rời plan                                                                                                                                                                       |
| Quản trị viên    | Xóa bình luận và ảnh đánh giá địa điểm, xóa bình luận của plan, ẩn plan vi phạm (hoàn lượt nếu là plan Premium), xử lý báo cáo (\*), quản lý affiliate link, quản lý mini game (xem, thêm, sửa, xóa), xem lịch sử giao dịch |
| Google, Facebook | Xác thực đăng nhập                                                                                                                                                                                                          |
| Dịch vụ Email    | Gửi mã xác thực                                                                                                                                                                                                             |
| Google Maps      | Tìm địa điểm, lấy thông tin địa điểm, tính quãng đường, hiển thị bản đồ                                                                                                                                                     |
| Cổng thanh toán  | Xử lý thanh toán mua lượt, trả kết quả giao dịch                                                                                                                                                                            |
| Hệ thống AI      | Tạo plan nháp và trả lời trợ lý.                                                                                                                                                                                            |

#### 3. Diagram 2: Khám phá plan

**Mục đích:** người xem tìm, đọc và tương tác với plan công khai.

**Actor:** Khách, Người dùng, Quản trị viên.

| Mã    | Use case                                      | Actor         | Ghi chú                                                                                                                              |
| ----- | --------------------------------------------- | ------------- | ------------------------------------------------------------------------------------------------------------------------------------ |
| KP-01 | Xem danh sách plan mẫu theo loại hình         | Khách         | Nghỉ dưỡng, sinh thái, khám phá, mạo hiểm, giải trí                                                                                  |
| KP-02 | Tìm kiếm plan                                 | Khách         | Theo điểm đến, loại hình, ngân sách, số ngày                                                                                         |
| KP-03 | Lọc và sắp xếp kết quả                        | Khách         | extend KP-02 (mới nhất, nhiều lượt thích, giá)                                                                                       |
| KP-04 | Tìm plan bằng ID                              | Khách         | Chỉ với plan public, chỉ để xem                                                                                                      |
| KP-05 | Xem chi tiết plan                             | Khách         | Thấy lịch trình, địa điểm, chi phí dự tính, quãng đường và thời gian (nếu là plan Premium). Không thấy thành viên và chi phí thực tế |
| KP-06 | Đọc bình luận                                 | Khách         | extend KP-05                                                                                                                         |
| KP-07 | Chia sẻ plan                                  | Khách         | Chỉ với plan public                                                                                                                  |
| KP-08 | Thích plan                                    | Người dùng    | include: Yêu cầu đăng nhập                                                                                                           |
| KP-09 | Lưu plan                                      | Người dùng    | include: Yêu cầu đăng nhập                                                                                                           |
| KP-10 | Bình luận                                     | Người dùng    | include: Yêu cầu đăng nhập                                                                                                           |
| KP-11 | Báo cáo plan, bình luận hoặc đánh giá vi phạm | Người dùng    | Tạo bản ghi REPORT                                                                                                                   |
| KP-12 | Xóa bình luận vi phạm                         | Quản trị viên |                                                                                                                                      |
| KP-13 | Ẩn plan vi phạm khỏi Khám phá                 | Quản trị viên | Không xóa dữ liệu. Plan Premium: hoàn 1 lượt cho trưởng nhóm                                                                         |
| KP-14 | Xem danh sách báo cáo và xử lý                | Quản trị viên | Đóng báo cáo là đã xử lý hoặc bỏ qua, kèm ghi chú                                                                                    |

#### 4. Diagram 3: Quản lý plan, route và địa điểm

**Mục đích:** tạo và chỉnh sửa lịch trình.

**Actor:** Người dùng, Trưởng nhóm, Google Maps.

| Mã    | Use case                           | Actor                    | Ghi chú                                                                                                                                                                                                                       |
| ----- | ---------------------------------- | ------------------------ | ----------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| QP-01 | Tạo plan                           | Người dùng               | include: Chọn loại plan (Standard hoặc Premium). Standard không tốn lượt, không giới hạn số lượng. Premium tốn 1 lượt; hết lượt thì từ chối và mời mua lượt (extend PR-01) hoặc tạo Standard. Người tạo trở thành Trưởng nhóm |
| QP-02 | Sửa thông tin plan                 | Trưởng nhóm              | Tên, điểm đến, mô tả, loại hình, ảnh bìa, ngày                                                                                                                                                                                |
| QP-03 | Đổi chế độ công khai hoặc riêng tư | Trưởng nhóm              | Bình luận, thích, lưu, chia sẻ bị ẩn khi chuyển riêng tư                                                                                                                                                                      |
| QP-04 | Xóa plan                           | Trưởng nhóm              | include: Xác nhận xóa. Thông báo cho thành viên. Plan Premium không hoàn lượt                                                                                                                                                 |
| QP-05 | Thêm, sửa, xóa route               | Trưởng nhóm              |                                                                                                                                                                                                                               |
| QP-06 | Chọn điểm mốc của route            | Trưởng nhóm              | Dùng để tính quãng đường (plan Premium)                                                                                                                                                                                       |
| QP-07 | Thêm địa điểm vào route            | Trưởng nhóm, Google Maps | include: Tìm địa điểm, Nhập chi phí dự tính. extend (chỉ plan Premium): Chọn phương tiện, Tính quãng đường và thời gian từ điểm mốc                                                                                           |
| QP-08 | Sửa, xóa địa điểm trong route      | Trưởng nhóm              | Tính lại quãng đường khi đổi thứ tự, phương tiện hoặc xóa điểm                                                                                                                                                                |
| QP-09 | Xem mã mời                         | Trưởng nhóm              | Mã mời cố định, chia sẻ cho người muốn tham gia                                                                                                                                                                               |
| QP-10 | Nâng cấp plan lên Premium          | Trưởng nhóm              | include: Xác nhận nâng cấp. Tốn 1 lượt, một chiều. extend PR-01 khi hết lượt. Mở tính năng Premium, tạo ô chi phí trống, thông báo thành viên                                                                                 |
| QP-11 | Sao chép plan mẫu                  | Người dùng               | Chỉ với plan public. Tạo plan Standard riêng tư, không tốn lượt                                                                                                                                                               |

#### 5. Diagram 4: Thành viên và chi phí

**Mục đích:** quản lý người tham gia và theo dõi chi phí.

**Actor:** Người dùng, Trưởng nhóm, Thành viên.

| Mã    | Use case                                                               | Actor                   | Áp dụng cho      | Ghi chú                                                                                                         |
| ----- | ---------------------------------------------------------------------- | ----------------------- | ---------------- | --------------------------------------------------------------------------------------------------------------- |
| TV-01 | Xin tham gia plan bằng mã mời                                          | Người dùng              | Mọi plan         | include: Xem trước plan. Trạng thái pending. Mọi người dùng xin được vào mọi plan                               |
| TV-02 | Hủy yêu cầu tham gia                                                   | Người dùng              | Mọi plan         | Chỉ khi yêu cầu còn pending                                                                                     |
| TV-03 | Duyệt hoặc từ chối yêu cầu                                             | Trưởng nhóm             | Mọi plan         | Duyệt thành active, người xin nhận thông báo. Duyệt vào plan Premium thì tạo ô chi phí trống cho thành viên mới |
| TV-04 | Xóa thành viên                                                         | Trưởng nhóm             | Mọi plan         | include: Xác nhận xóa. extend: Cảnh báo chưa tất toán (chỉ plan Premium)                                        |
| TV-05 | Rời plan                                                               | Thành viên              | Mọi plan         | include: Xác nhận rời. extend: Cảnh báo chưa tất toán (chỉ plan Premium). Trưởng nhóm không được rời            |
| TV-06 | Xem plan                                                               | Thành viên              | Mọi plan         | Đầy đủ thông tin dành cho thành viên. Plan Premium có thêm quãng đường và thời gian di chuyển                   |
| TV-07 | Xem chi phí dự tính                                                    | Thành viên, Trưởng nhóm | Mọi plan         | Chi phí dự tính theo địa điểm                                                                                   |
| TV-08 | Xem bảng chi phí thực tế và trạng thái đóng tiền của tất cả thành viên | Thành viên, Trưởng nhóm | **Plan Premium** | Thành viên xem được của mọi người, kể cả khi họ không có lượt nào                                               |
| TV-09 | Nhập hoặc sửa số tiền & trạng thái từng ô                              | Trưởng nhóm             | **Plan Premium** | Ô là một thành viên tại một địa điểm. Chỉ Trưởng nhóm sửa được                                                  |

Web chỉ ghi sổ chi phí, không giữ hay chuyển tiền giữa các thành viên.

#### 6. Diagram 5: Địa điểm và đánh giá

**Mục đích:** xem thông tin địa điểm, đánh giá và quản lý nội dung đi kèm. **Actor:** Khách, Người dùng, Quản trị viên, Google Maps.

| Mã    | Use case                                   | Actor         | Ghi chú                                                             |
| ----- | ------------------------------------------ | ------------- | ------------------------------------------------------------------- |
| DD-01 | Xem chi tiết địa điểm trong plan           | Khách         | include: Lấy thông tin địa điểm (Google Maps)                       |
| DD-02 | Đọc đánh giá và xem ảnh                    | Khách         |                                                                     |
| DD-03 | Xem link đặt phòng, vé, di chuyển          | Khách         | Affiliate, hiển thị cho mọi người                                   |
| DD-04 | Viết đánh giá (số sao và nội dung)         | Người dùng    | Mỗi người một đánh giá cho mỗi địa điểm. include: Yêu cầu đăng nhập |
| DD-05 | Đính kèm một ảnh                           | Người dùng    | extend DD-04. Chỉ khi địa điểm chưa đủ 10 ảnh                       |
| DD-06 | Sửa hoặc xóa đánh giá của mình             | Người dùng    | Xóa đánh giá giải phóng chỗ ảnh                                     |
| DD-07 | Báo cáo đánh giá hoặc ảnh vi phạm          | Người dùng    |                                                                     |
| DD-08 | Xóa đánh giá hoặc ảnh vi phạm              | Quản trị viên |                                                                     |
| DD-09 | Thêm, sửa, tắt affiliate link của địa điểm | Quản trị viên |                                                                     |

Địa điểm được tạo tự động khi người dùng thêm vào route. Không có use case thêm hay sửa địa điểm thủ công.

#### 7. Diagram 6: Mini game

**Mục đích:** gợi ý trò chơi cho nhóm và quản lý nội dung mini game. Mở cho tất cả mọi người.

**Actor:** Khách, Quản trị viên.

| Mã    | Use case                                        | Actor         | Ghi chú                                       |
| ----- | ----------------------------------------------- | ------------- | --------------------------------------------- |
| MG-01 | Xem danh sách mini game                         | Khách         |                                               |
| MG-02 | Lọc theo số người, thời gian, dụng cụ, nơi chơi | Khách         | extend MG-01                                  |
| MG-03 | Chọn ngẫu nhiên một trò                         | Khách         |                                               |
| MG-04 | Xem chi tiết và luật chơi                       | Khách         |                                               |
| MG-05 | Xem quảng cáo và link mua boardgame             | Khách         | Affiliate gắn với mini game                   |
| MG-06 | Xem, thêm, sửa, xóa mini game                   | Quản trị viên | Gồm luật chơi, nhãn dụng cụ và nơi chơi       |
| MG-07 | Thêm, sửa, xóa affiliate liên quan mini game    | Quản trị viên | ERD đã hỗ trợ qua AFFILIATE_LINK.mini_game_id |

Người dùng kế thừa Khách nên có tất cả use case của Khách.

#### 8. Diagram 7: Lượt tạo plan Premium và thanh toán

**Mục đích:** mua và theo dõi lượt tạo plan Premium.

**Actor:** Người dùng, Cổng thanh toán, Quản trị viên (tùy chọn), Hệ thống.

| Mã    | Use case                             | Actor                       | Ghi chú                                                                                                                     |
| ----- | ------------------------------------ | --------------------------- | --------------------------------------------------------------------------------------------------------------------------- |
| PR-01 | Xem các gói lượt và số dư            | Người dùng                  | Gói 1, 10, 20 lượt                                                                                                          |
| PR-02 | Chọn gói                             | Người dùng                  | Không giới hạn số lần mua                                                                                                   |
| PR-03 | Thanh toán                           | Người dùng, Cổng thanh toán | include: Chọn gói<br>include: Chọn phương thức thanh toán<br>include: Chuyển tới cổng thanh toán (MoMo, ngân hàng, ZaloPay) |
| PR-04 | Nhận kết quả thanh toán và cộng lượt | Cổng thanh toán             | Chỉ cộng lượt khi giao dịch thành công                                                                                      |
| PR-05 | Xem số dư và lịch sử mua, dùng lượt  | Người dùng                  |                                                                                                                             |
| PR-06 | Xem lịch sử giao dịch                | Quản trị viên               | Tùy chọn                                                                                                                    |
| PR-07 | Hoàn lượt khi plan Premium bị ẩn     | Hệ thống                    | Tự động khi quản trị viên ẩn plan (KP-13). Ghi sổ hoàn và gửi thông báo                                                     |

Lượt không hết hạn. Plan Premium đã tạo dùng vĩnh viễn.

#### 9. Diagram 8: Đăng nhập, đăng ký và thông báo

**Mục đích:** đăng nhập, hồ sơ cá nhân và thông báo.

**Actor:** Khách, Người dùng, Dịch vụ email, Google, Facebook.

| Mã    | Use case                                 | Actor         | Ghi chú                                                                                                                |
| ----- | ---------------------------------------- | ------------- | ---------------------------------------------------------------------------------------------------------------------- |
| TK-01 | Đăng nhập bằng tên tài khoản và mật khẩu | Khách         | Chỉ dùng được với tài khoản có mật khẩu. Use case gốc của TK-02                                                        |
| TK-02 | Quên mật khẩu                            | Khách         | extend TK-01. Chọn "Quên mật khẩu" ở màn đăng nhập                                                                     |
| TK-03 | Đặt lại mật khẩu                         | Khách         | extend TK-02 (có thể dừng giữa chừng). include TK-04 và TK-05. Xong thì về màn đăng nhập                               |
| TK-04 | Gửi mã xác thực                          | Dịch vụ email | include của TK-03. Gửi mã 6 chữ số tới email, hiệu lực 5 phút                                                          |
| TK-05 | Xác thực mã                              | Khách         | include của TK-03. Kiểm tra mã đúng, còn hạn, giới hạn nhập sai 5 lần                                                  |
| TK-06 | Tạo tài khoản (đăng ký)                  | Khách         | Nhập email. include TK-07                                                                                              |
| TK-07 | Đặt tên tài khoản và mật khẩu            | Khách         | include của TK-06. include TK-08                                                                                       |
| TK-08 | Xác thực email                           | Dịch vụ email | include của TK-07. Gửi mã 6 chữ số, người dùng nhập mã. Tài khoản chỉ được tạo khi mã đúng                             |
| TK-09 | Đăng nhập bằng Google                    | Khách         | include TK-10                                                                                                          |
| TK-10 | Xác thực với Google                      | Google        | include của TK-09                                                                                                      |
| TK-11 | Đăng nhập bằng Facebook                  | Khách         | include TK-12                                                                                                          |
| TK-12 | Xác thực với Facebook                    | Facebook      | include của TK-11                                                                                                      |
| TK-13 | Xem và sửa hồ sơ                         | Người dùng    | Tên hiển thị, ảnh đại diện, số lượt Premium còn lại                                                                    |
| TK-14 | Đổi mật khẩu                             | Người dùng    | extend TK-13. Nhập mật khẩu hiện tại và mật khẩu mới. Chỉ tài khoản có mật khẩu                                        |
| TK-15 | Đăng xuất                                | Người dùng    |                                                                                                                        |
| TK-16 | Xem thông báo                            | Người dùng    | Danh sách thông báo mới và cũ                                                                                          |
| TK-17 | Đánh dấu thông báo đã đọc                | Người dùng    | extend TK-16. Từng thông báo hoặc tất cả                                                                               |
| TK-18 | Thao tác hành động từ thông báo          | Người dùng    | extend TK-16, chỉ khi thông báo có hành động. Ví dụ: duyệt hoặc từ chối yêu cầu tham gia (TV-03), mở plan, xem chi phí |

#### 10. Diagram 9: Tích hợp AI

Mục đích: tạo plan nháp và hỗ trợ chỉnh sửa plan bằng AI.

Actor: Người dùng, Trưởng nhóm, Thành viên, Quản trị viên, Hệ thống AI, Google Maps.

| Mã    | Use case                             | Người dùng                                | Ghi chú                                                                                                                                                                                                  |
| ----- | ------------------------------------ | ----------------------------------------- | -------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| AI-01 | Tạo plan nháp bằng AI                | Người dùng<br>Hệ thống AI<br>Google Maps  | Nhập điểm đến, số ngày, số người, ngân sách, sở thích.<br>include: Kiểm tra hạn mức AI.<br>Mọi địa điểm AI đưa ra phải có place_id từ Google Maps<br>plan nháp chưa lưu cho tới khi người dùng xác nhận. |
| AI-02 | Lưu plan nháp thành plan Standard    | Người dùng                                | Không tốn lượt Premium; người lưu trở thành trưởng nhóm.                                                                                                                                                 |
| AI-03 | Hỏi trợ lý trong plan                | Trưởng nhóm<br>Hệ thống AI<br>Google Maps | include: Kiểm tra hạn mức AI.<br>Trợ lý đọc plan hiện tại và đề xuất thay đổi; chỉ trưởng nhóm dùng được.                                                                                                |
| AI-04 | Xác nhận hoặc bỏ đề xuất của AI      | Trưởng nhóm                               | extend AI-03. Chỉ khi xác nhận mới ghi vào plan; sau đó tính lại chi phí và quãng đường (plan Premium).                                                                                                  |
| AI-05 | Kiểm tra hạn mức AI                  | Hệ thống                                  | include của AI-01 và AI-03. Giới hạn theo ngày và theo plan; hết hạn mức thì từ chối và báo rõ                                                                                                           |
| AI-06 | Xem số lượt AI còn lại               | Người dùng<br>Trưởng nhóm                 | Còn lại trong ngày và trong plan.                                                                                                                                                                        |
| AI-07 | Xem kết quả AI đã áp dụng trong plan | Thành viên                                | Thành viên chỉ xem thay đổi đã áp dụng, không xem hội thoại của trưởng nhóm.                                                                                                                             |
| AI-08 | Xem thống kê dùng AI và chi phí      | Quản trị viên                             | Token theo ngày và theo plan; tạm tắt AI khi vượt ngân sách ngày.                                                                                                                                        |

### II. ACTIVITY DIAGRAM: Danh sách 8 activity diagram

Quy ước: **ND** là Actor chính, **HT** là hệ thống, **TN** là Trưởng nhóm.

#### 1. Tạo plan (QP-01)

| **Use case**                                                                                                                                          | QP-01 – Tạo plan                                                                                                                                                                                                                                                                                                        |
| ----------------------------------------------------------------------------------------------------------------------------------------------------- | ----------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| **Mô tả**                                                                                                                                             | Cho phép người dùng tạo một plan du lịch mới. Plan có hai loại: Standard (không tốn lượt, không giới hạn số lượng) và Premium (tốn 1 lượt tạo plan Premium).                                                                                                                                                            |
| **Actor chính**                                                                                                                                       | Người dùng                                                                                                                                                                                                                                                                                                              |
| **Actor phụ**                                                                                                                                         | Không có                                                                                                                                                                                                                                                                                                                |
| **Điều kiện tiên quyết**                                                                                                                              | Người dùng đã đăng nhập.                                                                                                                                                                                                                                                                                                |
| **Điều kiện kích hoạt**                                                                                                                               | Người dùng bấm "Tạo plan" (hoặc thẻ "Tạo plan mới") ở màn hình "Plan của tôi".                                                                                                                                                                                                                                          |
| **Hậu điều kiện**                                                                                                                                     | Thành công: Plan mới được lưu và hiển thị ở tab "Đã tạo". Người tạo là Trưởng nhóm đồng thời là thành viên active. Plan có ID và mã mời cố định. Plan Standard: số lượt không đổi. Plan Premium: số lượt giảm 1 và có một dòng sổ consume_create gắn với plan. Thất bại hoặc hủy: Không có plan mới, số lượt không đổi. |
| **Luồng sự kiện chính (Basic Flow)**                                                                                                                  |                                                                                                                                                                                                                                                                                                                         |
| **Actor**                                                                                                                                             | **System**                                                                                                                                                                                                                                                                                                              |
| 1\. ND vào "Plan của tôi" và bấm "Tạo plan".                                                                                                          |                                                                                                                                                                                                                                                                                                                         |
|                                                                                                                                                       | 2\. HT hiển thị biểu mẫu tạo plan, mục "Loại plan" (Standard mặc định) và số lượt Premium còn lại.                                                                                                                                                                                                                      |
| 3\. ND nhập thông tin plan: tên, điểm đến, loại hình du lịch, ngày bắt đầu, ngày kết thúc, mô tả, ảnh bìa, chế độ hiển thị (riêng tư hoặc công khai). |                                                                                                                                                                                                                                                                                                                         |
| 4\. ND chọn loại plan.                                                                                                                                |                                                                                                                                                                                                                                                                                                                         |
|                                                                                                                                                       | 5\. HT kiểm tra: nếu ND chọn Premium thì số lượt phải ≥ 1.                                                                                                                                                                                                                                                              |
| 6\. ND bấm "Tạo plan".                                                                                                                                |                                                                                                                                                                                                                                                                                                                         |
|                                                                                                                                                       | 7\. HT kiểm tra thông tin bắt buộc và tính hợp lệ của dữ liệu.                                                                                                                                                                                                                                                          |
|                                                                                                                                                       | 8\. HT trong một giao dịch duy nhất: tạo plan đúng loại đã chọn, sinh ID và mã mời cố định, ghi người tạo là Trưởng nhóm đang hoạt động; nếu là Premium thì trừ 1 lượt và ghi sổ.                                                                                                                                       |
|                                                                                                                                                       | 9\. HT thông báo tạo plan thành công và hiển thị plan vừa tạo để ND thêm route và địa điểm.                                                                                                                                                                                                                             |
| **Luồng sự kiện thay thế (Alternative Flow)**                                                                                                         |                                                                                                                                                                                                                                                                                                                         |
| **Actor**                                                                                                                                             | **System**                                                                                                                                                                                                                                                                                                              |
|                                                                                                                                                       | A1. Chọn Standard (bước 4): HT bỏ qua kiểm tra lượt, tiếp tục bước 6.                                                                                                                                                                                                                                                   |
|                                                                                                                                                       | A2. Chọn Premium và còn lượt (bước 4): HT xác nhận còn lượt, tiếp tục bước 6.                                                                                                                                                                                                                                           |
| A3. ND hủy (bước 6): HT không lưu thông tin đang nhập, quay lại "Plan của tôi", kết thúc use case.                                                    |                                                                                                                                                                                                                                                                                                                         |
| **Luồng sự kiện ngoại lệ (Exception Flow)**                                                                                                           |                                                                                                                                                                                                                                                                                                                         |
| **Actor**                                                                                                                                             | **System**                                                                                                                                                                                                                                                                                                              |
|                                                                                                                                                       | E1. Chọn Premium nhưng hết lượt (bước 5): HT báo "Bạn đã hết lượt tạo plan Premium" và đưa 2 lựa chọn: "Mua lượt" (PR-01, giữ nguyên dữ liệu đã nhập, mua xong quay lại) hoặc "Tạo plan Standard". Không tạo plan, không trừ lượt.                                                                                      |
|                                                                                                                                                       | E2. Thiếu thông tin bắt buộc (bước 7): HT báo lỗi từng trường, ND bổ sung rồi gửi lại.                                                                                                                                                                                                                                  |
|                                                                                                                                                       | E3. Lỗi hệ thống khi lưu (bước 8): không tạo plan, không trừ lượt, báo lỗi và cho thử lại.                                                                                                                                                                                                                              |
|                                                                                                                                                       | E4. Bấm tạo nhiều lần hoặc mở hai tab: chỉ tạo 1 plan và chỉ trừ 1 lượt; số lượt không bao giờ âm.                                                                                                                                                                                                                      |

#### 2. Tạo route và thêm địa điểm (QP-05, QP-07)

| **Use case**                                                                             | QP-05, QP-07 – Tạo route và thêm địa điểm                                                                                                                          |
| ---------------------------------------------------------------------------------------- | ------------------------------------------------------------------------------------------------------------------------------------------------------------------ |
| **Mô tả**                                                                                | Cho phép Trưởng nhóm tạo route, tìm và thêm địa điểm vào route. Với plan Premium, hệ thống tự động tính quãng đường và thời gian từ điểm mốc đến địa điểm mới.     |
| **Actor chính**                                                                          | Trưởng nhóm                                                                                                                                                        |
| **Actor phụ**                                                                            | Google Maps                                                                                                                                                        |
| **Điều kiện tiên quyết**                                                                 | Plan đã được tạo; người dùng là Trưởng nhóm của plan; plan đang active.                                                                                            |
| **Điều kiện kích hoạt**                                                                  | Trưởng nhóm bấm "Tạo route" hoặc "Thêm địa điểm".                                                                                                                  |
| **Hậu điều kiện**                                                                        | Địa điểm được lưu vào route, chi phí dự tính được cập nhật. Plan Premium: quãng đường, thời gian từ mốc được cập nhật và có ô chi phí trống cho thành viên active. |
| **Luồng sự kiện chính (Basic Flow)**                                                     |                                                                                                                                                                    |
| **Actor**                                                                                | **System**                                                                                                                                                         |
| 1\. TN vào plan và bấm "Tạo route".                                                      |                                                                                                                                                                    |
|                                                                                          | 2\. HT khởi tạo một route mới thuộc plan.                                                                                                                          |
| 3\. TN bấm "Thêm điểm mốc" hoặc "Thêm địa điểm".                                         |                                                                                                                                                                    |
|                                                                                          | 4\. HT hiển thị ô tìm kiếm địa điểm.                                                                                                                               |
| 5\. TN nhập từ khóa.                                                                     |                                                                                                                                                                    |
|                                                                                          | 6\. HT tìm qua Google Maps và hiển thị danh sách địa điểm phù hợp.                                                                                                 |
| 7\. TN chọn một địa điểm.                                                                |                                                                                                                                                                    |
|                                                                                          | 8\. HT hiển thị giao diện thiết lập: mục (di chuyển, nơi ở, ăn uống, cà phê, vui chơi, mua sắm), chi phí dự tính theo đầu người, ghi chú, thứ tự.                  |
| 9\. TN nhập thông tin và bấm "Thêm vào route".                                           |                                                                                                                                                                    |
|                                                                                          | 10\. HT lưu địa điểm vào route (tạo bản ghi LOCATION nếu chưa có) và cập nhật chi phí dự tính.                                                                     |
|                                                                                          | 11\. Nếu plan là Premium và route đã có điểm mốc, HT tự tính quãng đường và thời gian từ mốc đến địa điểm mới theo phương tiện (mặc định xe máy).                  |
|                                                                                          | 12\. Nếu plan là Premium, HT tạo ô chi phí trống cho mỗi thành viên active tại địa điểm mới.                                                                       |
| 13\. TN tiếp tục thêm địa điểm hoặc kết thúc.                                            |                                                                                                                                                                    |
| **Luồng sự kiện thay thế (Alternative Flow)**                                            |                                                                                                                                                                    |
| **Actor**                                                                                | **System**                                                                                                                                                         |
|                                                                                          | 6.1. Không tìm thấy: HT báo không có kết quả, TN nhập lại từ bước 5.                                                                                               |
| 9.1. TN bấm "Hủy": HT bỏ thao tác, quay lại danh sách địa điểm, không thêm gì vào route. |                                                                                                                                                                    |
|                                                                                          | 11.1. Plan Standard: bỏ qua bước 11 và 12.                                                                                                                         |
|                                                                                          | 11.2. Plan Premium nhưng chưa có điểm mốc: HT gợi ý chọn mốc (QP-06). Sau khi chọn mốc, HT tính cho toàn bộ route.                                                 |
| 13.1. TN không thêm nữa: kết thúc use case.                                              |                                                                                                                                                                    |
| **Luồng sự kiện ngoại lệ (Exception Flow)**                                              |                                                                                                                                                                    |
| **Actor**                                                                                | **System**                                                                                                                                                         |
|                                                                                          | E1. Google Maps lỗi khi tìm địa điểm: HT báo lỗi và cho thử lại.                                                                                                   |
|                                                                                          | E2. Thông tin địa điểm thiếu hoặc không hợp lệ: HT báo lỗi, yêu cầu bổ sung.                                                                                       |
|                                                                                          | E3. Google Maps lỗi khi tính quãng đường: vẫn lưu địa điểm, hiển thị "chưa tính quãng đường" và cho tính lại sau.                                                  |
|                                                                                          | E4. Lỗi khi lưu: không ghi nhận địa điểm vào route.                                                                                                                |

#### 3. Tham gia plan (TV-01, TV-02, TV-03)

| **Use case**                                                                                             | TV-01, TV-02, TV-03 – Tham gia plan                                                                                                                                                        |
| -------------------------------------------------------------------------------------------------------- | ------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------ |
| **Mô tả**                                                                                                | Người dùng gửi yêu cầu tham gia plan bằng mã mời. Trưởng nhóm duyệt hoặc từ chối. Người dùng có thể hủy yêu cầu khi đang chờ duyệt.                                                        |
| **Actor chính**                                                                                          | Người dùng                                                                                                                                                                                 |
| **Actor phụ**                                                                                            | Trưởng nhóm                                                                                                                                                                                |
| **Điều kiện tiên quyết**                                                                                 | Plan đang tồn tại; người dùng đã đăng nhập và chưa là thành viên active.                                                                                                                   |
| **Điều kiện kích hoạt**                                                                                  | Người dùng bấm "Nhập mã mời để tham gia".                                                                                                                                                  |
| **Hậu điều kiện**                                                                                        | Thành công: người dùng thành thành viên active sau khi được duyệt. Không thành công hoặc hủy: người dùng không thành thành viên; trạng thái yêu cầu được cập nhật tương ứng.               |
| **Luồng sự kiện chính (Basic Flow)**                                                                     |                                                                                                                                                                                            |
| **Actor**                                                                                                | **System**                                                                                                                                                                                 |
| 1\. ND bấm "Nhập mã mời để tham gia".                                                                    |                                                                                                                                                                                            |
|                                                                                                          | 2\. HT hiển thị biểu mẫu nhập mã mời.                                                                                                                                                      |
| 3\. ND nhập mã mời của plan muốn tham gia.                                                               |                                                                                                                                                                                            |
|                                                                                                          | 4\. HT kiểm tra mã và hiển thị phần xem trước của plan (không có thành viên và chi phí).                                                                                                   |
| 5\. ND bấm "Xin tham gia".                                                                               |                                                                                                                                                                                            |
|                                                                                                          | 6\. HT ghi nhận yêu cầu với trạng thái pending.                                                                                                                                            |
|                                                                                                          | 7\. HT gửi thông báo đến TN và hiển thị ND trong danh sách chờ duyệt.                                                                                                                      |
| 8\. ND chờ kết quả.                                                                                      |                                                                                                                                                                                            |
| 9\. TN mở danh sách yêu cầu và bấm "Duyệt".                                                              |                                                                                                                                                                                            |
|                                                                                                          | 10\. HT cập nhật trạng thái thành active (vai trò thành viên, ghi thời điểm tham gia) và thêm ND vào danh sách thành viên. Nếu plan là Premium, tạo ô chi phí trống cho ND ở mọi địa điểm. |
|                                                                                                          | 11\. HT gửi thông báo tham gia thành công đến ND.                                                                                                                                          |
| **Luồng sự kiện thay thế (Alternative Flow)**                                                            |                                                                                                                                                                                            |
| **Actor**                                                                                                | **System**                                                                                                                                                                                 |
|                                                                                                          | 3.1. Mã không hợp lệ: báo mã không hợp lệ, ND nhập lại (quay lại bước 2).                                                                                                                  |
|                                                                                                          | 3.2. Plan đã bị xóa: báo plan không còn tồn tại, ND có thể nhập mã khác.                                                                                                                   |
| 4.1. ND hủy sau khi xem trước: không tạo yêu cầu, không gửi thông báo.                                   |                                                                                                                                                                                            |
|                                                                                                          | 5.1. ND đang active: mở thẳng plan, không tạo yêu cầu. ND đang pending: báo "đang chờ duyệt".                                                                                              |
|                                                                                                          | 5.2. ND từng left, removed, rejected, cancelled: gửi lại yêu cầu, bản ghi cũ chuyển về pending.                                                                                            |
| 8.1. ND hủy yêu cầu khi đang chờ: HT đổi trạng thái thành cancelled, xóa khỏi danh sách chờ và báo TN.   |                                                                                                                                                                                            |
| 9.1. TN bấm "Từ chối": HT đổi thành rejected, không thêm vào danh sách thành viên và báo từ chối cho ND. |                                                                                                                                                                                            |
| **Luồng sự kiện ngoại lệ (Exception Flow)**                                                              |                                                                                                                                                                                            |
| **Actor**                                                                                                | **System**                                                                                                                                                                                 |
|                                                                                                          | E1. Lỗi khi gửi yêu cầu: báo thất bại, không ghi yêu cầu.                                                                                                                                  |
|                                                                                                          | E2. Lỗi khi cập nhật kết quả duyệt: báo lỗi, không đổi trạng thái hay danh sách thành viên.                                                                                                |

#### 4. Rời plan hoặc xóa thành viên (TV-04, TV-05)

| **Use case**                                  | TV-04, TV-05 – Rời plan, Xóa thành viên khỏi plan                                                                                                                                                               |
| --------------------------------------------- | --------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| **Mô tả**                                     | Thành viên chủ động rời plan hoặc Trưởng nhóm xóa một thành viên. Hệ thống kiểm tra tình trạng tất toán (chỉ plan Premium) và hiển thị hộp thoại xác nhận trước khi thực hiện. Trưởng nhóm không được rời plan. |
| **Actor chính**                               | Thành viên, Trưởng nhóm                                                                                                                                                                                         |
| **Actor phụ**                                 | Không có                                                                                                                                                                                                        |
| **Điều kiện tiên quyết**                      | Người dùng đã đăng nhập và là thành viên active. Xóa thành viên: người thực hiện là Trưởng nhóm.                                                                                                                |
| **Điều kiện kích hoạt**                       | Thành viên chọn "Rời plan" hoặc Trưởng nhóm chọn "Xóa thành viên".                                                                                                                                              |
| **Hậu điều kiện**                             | Thành công: trạng thái thành viên thành left (tự rời) hoặc removed (bị xóa). Hủy thao tác: thành viên giữ nguyên.                                                                                               |
| **Luồng sự kiện chính (Basic Flow)**          |                                                                                                                                                                                                                 |
| **Actor**                                     | **System**                                                                                                                                                                                                      |
| 1\. Thành viên bấm "Rời plan".                |                                                                                                                                                                                                                 |
|                                               | 2\. HT hiển thị hộp thoại "Xác nhận rời plan".                                                                                                                                                                  |
| 3\. Thành viên bấm "Rời plan".                |                                                                                                                                                                                                                 |
|                                               | 4\. HT chuyển trạng thái thành viên thành left và gửi thông báo cho Trưởng nhóm.                                                                                                                                |
| 5\. TN bấm "Xóa thành viên".                  |                                                                                                                                                                                                                 |
|                                               | 6\. HT hiển thị hộp thoại "Xác nhận xóa thành viên".                                                                                                                                                            |
| 7\. TN bấm "Xóa".                             |                                                                                                                                                                                                                 |
|                                               | 8\. HT chuyển trạng thái thành removed và gửi thông báo cho thành viên bị xóa.                                                                                                                                  |
| **Luồng sự kiện thay thế (Alternative Flow)** |                                                                                                                                                                                                                 |
| **Actor**                                     | **System**                                                                                                                                                                                                      |
|                                               | 2.1 / 6.1. Plan Premium còn ô chưa tất toán (chưa nhập số tiền, Chưa đóng, Thiếu): hộp thoại hiển thị cảnh báo chưa tất toán, vẫn cho tiếp tục.                                                                 |
| 3.1 / 7.1. Bấm "Hủy": không thay đổi gì.      |                                                                                                                                                                                                                 |
|                                               | —. Chi phí của người rời: nếu chưa đóng đồng nào thì các ô bị loại khỏi bảng; nếu đã có giao dịch thì giữ nguyên các ô, ghi "Đã rời nhóm".                                                                      |
|                                               | —. Trưởng nhóm không có nút "Rời plan"; muốn bỏ plan thì dùng "Xóa plan" (QP-04).                                                                                                                               |

#### 5. Theo dõi chi phí (TV-07 đến TV-10)

| **Use case**                                                             | TV-07 → TV-10 – Theo dõi chi phí                                                                                                                                                                                                    |
| ------------------------------------------------------------------------ | ----------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| **Mô tả**                                                                | Trưởng nhóm theo dõi chi phí dự tính và (với plan Premium) chi phí thực tế bằng cách sửa số tiền và đổi trạng thái từng ô. Hệ thống tự tính tổng chi phí, khoản đã thu, khoản còn thiếu. Thành viên xem thông tin chi phí của plan. |
| **Actor chính**                                                          | Trưởng nhóm                                                                                                                                                                                                                         |
| **Actor phụ**                                                            | Thành viên                                                                                                                                                                                                                          |
| **Điều kiện tiên quyết**                                                 | Plan đã tạo, route và địa điểm đã được thêm.                                                                                                                                                                                        |
| **Điều kiện kích hoạt**                                                  | Trưởng nhóm hoặc thành viên vào mục "Chi phí" của plan.                                                                                                                                                                             |
| **Hậu điều kiện**                                                        | Chi phí dự tính, chi phí thực tế (plan Premium), trạng thái đóng tiền và các tổng tiền được cập nhật và hiển thị cho thành viên.                                                                                                    |
| **Luồng sự kiện chính (Basic Flow)**                                     |                                                                                                                                                                                                                                     |
| **Actor**                                                                | **System**                                                                                                                                                                                                                          |
| 1\. TN thêm một địa điểm vào route.                                      |                                                                                                                                                                                                                                     |
|                                                                          | 2\. HT lấy chi phí dự tính của địa điểm, cập nhật bảng chi phí dự tính và tổng theo từng mục.                                                                                                                                       |
| 3\. TN vào mục "Chi phí".                                                |                                                                                                                                                                                                                                     |
|                                                                          | 4\. HT kiểm tra loại plan (Standard hoặc Premium).                                                                                                                                                                                  |
|                                                                          | 5\. Nếu là plan Premium, HT hiển thị bảng chi phí dự tính và bảng chi phí thực tế (ô theo thành viên × địa điểm).                                                                                                                   |
| 6\. TN chỉnh số tiền và đổi trạng thái các ô trong bảng chi phí thực tế. |                                                                                                                                                                                                                                     |
|                                                                          | 7\. HT tự tính tổng chi phí thực tế, số tiền đã thu và số tiền còn thiếu theo trạng thái từng ô.                                                                                                                                    |
| 8\. Thành viên vào mục "Chi phí".                                        |                                                                                                                                                                                                                                     |
|                                                                          | 9\. HT hiển thị bảng chi phí dự tính, chi phí thực tế của tất cả thành viên và tình trạng đóng tiền.                                                                                                                                |
| **Luồng sự kiện thay thế (Alternative Flow)**                            |                                                                                                                                                                                                                                     |
| **Actor**                                                                | **System**                                                                                                                                                                                                                          |
|                                                                          | 4.1. Plan Standard: chỉ hiển thị bảng chi phí dự tính; không có chi phí thực tế và bảng đóng tiền.                                                                                                                                  |
|                                                                          | 6.1. TN không thay đổi số tiền: HT giữ nguyên số hiện tại.                                                                                                                                                                          |
| **Luồng sự kiện ngoại lệ (Exception Flow)**                              |                                                                                                                                                                                                                                     |
| **Actor**                                                                | **System**                                                                                                                                                                                                                          |
|                                                                          | E1. Số tiền không hợp lệ (âm, không phải số): HT từ chối và giữ số cũ.                                                                                                                                                              |
|                                                                          | —. Khi TN cập nhật chi phí thực tế, thành viên active nhận thông báo cost_updated (gộp nếu cập nhật liên tục).                                                                                                                      |

#### 6. Viết đánh giá địa điểm (DD-04, DD-05)

| **Use case**                                                       | DD-04, DD-05 – Viết đánh giá địa điểm                                                                                                                  |
| ------------------------------------------------------------------ | ------------------------------------------------------------------------------------------------------------------------------------------------------ |
| **Mô tả**                                                          | Người dùng chấm điểm 1–5 sao, viết nội dung và có thể đính kèm 1 ảnh. Mỗi người chỉ viết một đánh giá cho mỗi địa điểm. Mỗi địa điểm có tối đa 10 ảnh. |
| **Actor chính**                                                    | Người dùng                                                                                                                                             |
| **Actor phụ**                                                      | Không có                                                                                                                                               |
| **Điều kiện tiên quyết**                                           | Đã đăng nhập, truy cập một địa điểm qua plan hoặc nút "Đọc đánh giá".                                                                                  |
| **Điều kiện kích hoạt**                                            | Bấm "Viết đánh giá" tại địa điểm.                                                                                                                      |
| **Hậu điều kiện**                                                  | Đánh giá được lưu; tổng số lượt đánh giá, điểm trung bình và thống kê số sao của địa điểm được cập nhật.                                               |
| **Luồng sự kiện chính (Basic Flow)**                               |                                                                                                                                                        |
| **Actor**                                                          | **System**                                                                                                                                             |
| 1\. ND mở địa điểm và bấm "Viết đánh giá".                         |                                                                                                                                                        |
|                                                                    | 2\. HT hiển thị biểu mẫu: số sao, nội dung, tải ảnh.                                                                                                   |
| 3\. ND chọn 1–5 sao và nhập nội dung.                              |                                                                                                                                                        |
| 4\. ND tải ảnh đính kèm (nếu có).                                  |                                                                                                                                                        |
| 5\. ND bấm "Gửi đánh giá".                                         |                                                                                                                                                        |
|                                                                    | 6\. HT lưu đánh giá và ảnh.                                                                                                                            |
|                                                                    | 7\. HT cập nhật tổng số đánh giá, điểm trung bình, thống kê theo từng mức sao.                                                                         |
|                                                                    | 8\. HT hiển thị đánh giá vừa đăng trong danh sách.                                                                                                     |
| **Luồng sự kiện thay thế (Alternative Flow)**                      |                                                                                                                                                        |
| **Actor**                                                          | **System**                                                                                                                                             |
| 4.1. Không tải ảnh: bỏ qua bước tải ảnh, gửi đánh giá bình thường. |                                                                                                                                                        |
| 5.1. ND sửa nội dung hoặc ảnh trước khi gửi: quay lại bước 3.      |                                                                                                                                                        |
| **Luồng sự kiện ngoại lệ (Exception Flow)**                        |                                                                                                                                                        |
| **Actor**                                                          | **System**                                                                                                                                             |
|                                                                    | E1. Địa điểm đã đủ 10 ảnh: từ chối tải thêm ảnh và báo "Địa điểm đã đạt giới hạn 10 ảnh"; vẫn gửi được đánh giá không ảnh.                             |
|                                                                    | E2. ND đã đánh giá địa điểm này: không hiển thị ô viết đánh giá mới, chỉ cho sửa hoặc xóa đánh giá của mình.                                           |
|                                                                    | E3. Số sao hoặc nội dung không hợp lệ: báo lỗi, yêu cầu chỉnh sửa.                                                                                     |

#### 7. Sao chép plan mẫu

| **Mã**                                                                            | QP-11                                                                                                                                                                                                                                                                                                                                                                                                                 |
| --------------------------------------------------------------------------------- | --------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| **Tên use case**                                                                  | Sao chép plan mẫu                                                                                                                                                                                                                                                                                                                                                                                                     |
| **Mô tả**                                                                         | Cho phép người dùng sao chép một plan công khai thành plan riêng của mình để chỉnh sửa. Bản sao luôn là plan Standard, riêng tư, không tốn lượt Premium. Hệ thống ghi nhận plan nguồn trực tiếp để hiển thị nhãn "Sao chép từ"                                                                                                                                                                                        |
| **Actor chính**                                                                   | Người dùng                                                                                                                                                                                                                                                                                                                                                                                                            |
| **Actor phụ**                                                                     | Không có                                                                                                                                                                                                                                                                                                                                                                                                              |
| **Điều kiện tiên quyết**                                                          | Người dùng đã đăng nhập. Plan nguồn đang công khai và hoạt động. Người dùng không phải Trưởng nhóm của plan nguồn (nút bị ẩn với Trưởng nhóm)                                                                                                                                                                                                                                                                         |
| **Điều kiện kích hoạt**                                                           | Người dùng bấm "Sao chép plan này" ở màn Xem plan                                                                                                                                                                                                                                                                                                                                                                     |
| **Điều kiện hậu (thành công)**                                                    | Một plan mới được tạo và hiển thị ở tab "Đã tạo": loại Standard, riêng tư, có ID và mã mời mới, tên do người dùng đặt, ảnh bìa trống, ngày bắt đầu và kết thúc trống, người sao chép là Trưởng nhóm. Route, điểm mốc, địa điểm, ghi chú và chi phí dự tính được sao chép. Ghi nguồn là plan vừa sao chép (chỉ một cấp). Không trừ lượt. Không có thông báo nào gửi cho tác giả plan nguồn. Plan nguồn không thay đổi  |
| **Điều kiện hậu (thất bại hoặc hủy)**                                             | Không có plan mới nào được tạo hay lưu vào hệ thống                                                                                                                                                                                                                                                                                                                                                                   |
| **Luồng sự kiện chính**                                                           |                                                                                                                                                                                                                                                                                                                                                                                                                       |
| **Actor**                                                                         | **Hệ thống**                                                                                                                                                                                                                                                                                                                                                                                                          |
| 1\. Người dùng bấm "Sao chép plan này"                                            |                                                                                                                                                                                                                                                                                                                                                                                                                       |
|                                                                                   | 2\. Kiểm tra người dùng đã đăng nhập và plan nguồn còn công khai, còn hoạt động                                                                                                                                                                                                                                                                                                                                       |
|                                                                                   | 3\. Hiển thị hộp thoại sao chép gồm: ô **Tên plan** điền sẵn "Bản sao của \[tên plan gốc\]" (cho sửa); danh sách **sẽ sao chép** (route, điểm mốc, địa điểm, ghi chú, chi phí dự tính); danh sách **không sao chép** (ảnh bìa, ngày đi, thành viên, chi phí thực tế, quãng đường, thích, lưu, bình luận); lưu ý bản sao là plan Standard riêng tư, không tốn lượt, muốn có tính năng Premium thì nâng cấp bằng 1 lượt |
| 4\. Người dùng kiểm tra, sửa tên nếu cần, bấm "Sao chép"                          |                                                                                                                                                                                                                                                                                                                                                                                                                       |
|                                                                                   | 5\. Kiểm tra lại plan nguồn vẫn khả dụng và tên plan hợp lệ                                                                                                                                                                                                                                                                                                                                                           |
|                                                                                   | 6\. Tạo plan mới trong một giao dịch: ID ngẫu nhiên, mã mời mới, loại Standard, riêng tư, ảnh bìa và ngày để trống, giữ nguyên điểm đến, mô tả, loại hình. Gán người dùng làm Trưởng nhóm đang hoạt động. Ghi plan nguồn trực tiếp                                                                                                                                                                                    |
|                                                                                   | 7\. Sao chép route (tên, thứ tự), điểm mốc, địa điểm trong route (mục, thứ tự, giờ, phương tiện, ghi chú, chi phí dự tính). Địa điểm trỏ tới cùng bản ghi địa điểm sẵn có, không tạo trùng                                                                                                                                                                                                                            |
|                                                                                   | 8\. Tính tổng chi phí dự tính của bản sao                                                                                                                                                                                                                                                                                                                                                                             |
|                                                                                   | 9\. Thông báo sao chép thành công và chuyển tới màn Chỉnh sửa plan của bản sao, kèm gợi ý các bước tiếp theo: thêm ảnh bìa, đặt ngày đi, mời bạn bè bằng mã mời, nâng cấp Premium                                                                                                                                                                                                                                     |
| **Luồng sự kiện thay thế**                                                        |                                                                                                                                                                                                                                                                                                                                                                                                                       |
| **Điều kiện**                                                                     | **Xử lý**                                                                                                                                                                                                                                                                                                                                                                                                             |
| Tại bước 1, người dùng là khách                                                   | Hệ thống yêu cầu đăng nhập. Sau khi đăng nhập quay lại đúng plan và mở hộp thoại sao chép (tiếp tục từ bước 3)                                                                                                                                                                                                                                                                                                        |
| Tại bước 3 hoặc 4, người dùng bấm "Hủy" hoặc đóng hộp thoại                       | Hệ thống đóng hộp thoại, không tạo plan, người dùng ở lại màn Xem plan. Kết thúc use case                                                                                                                                                                                                                                                                                                                             |
| Tại bước 5, tên plan để trống hoặc không hợp lệ                                   | Hệ thống báo lỗi ở ô tên, giữ hộp thoại. Quay lại bước 4                                                                                                                                                                                                                                                                                                                                                              |
| Tại bước 2 hoặc 5, plan nguồn không còn khả dụng (chuyển riêng tư, bị ẩn, bị xóa) | Hệ thống báo "Plan này không còn khả dụng để sao chép", đóng hộp thoại, không tạo plan. Kết thúc use case                                                                                                                                                                                                                                                                                                             |
| Tại bước 3, plan nguồn là plan Premium                                            | Hộp thoại hiển thị thêm lưu ý: quãng đường và chi phí thực tế không được sao chép, bản sao vẫn là plan Standard                                                                                                                                                                                                                                                                                                       |
| Tại bước 4, người dùng có 0 lượt Premium                                          | Vẫn sao chép bình thường, hệ thống không kiểm tra lượt                                                                                                                                                                                                                                                                                                                                                                |
| Tại bước 6, plan nguồn cũng là một bản sao (đã có nguồn)                          | Bản sao mới ghi nguồn là **plan đang được sao chép**, không truy ngược về plan gốc ban đầu                                                                                                                                                                                                                                                                                                                            |
| Luồng sự kiện ngoại lệ                                                            |                                                                                                                                                                                                                                                                                                                                                                                                                       |
| **Điều kiện**                                                                     | **Xử lý**                                                                                                                                                                                                                                                                                                                                                                                                             |
| Tại bước 6 đến 8, lỗi khi lưu dữ liệu                                             | Hệ thống hủy toàn bộ giao dịch, không để lại plan dở dang, thông báo sao chép thất bại. Hộp thoại giữ nguyên tên đã nhập để người dùng thử lại                                                                                                                                                                                                                                                                        |
| Người dùng bấm "Sao chép" nhiều lần liên tiếp                                     | Hệ thống khóa nút sau lần bấm đầu tiên và bỏ qua yêu cầu trùng, chỉ tạo một bản sao                                                                                                                                                                                                                                                                                                                                   |
| Phiên đăng nhập hết hạn ở bước 4 hoặc 5                                           | Hệ thống chuyển tới màn đăng nhập, sau đó quay lại hộp thoại sao chép                                                                                                                                                                                                                                                                                                                                                 |
| Người dùng vượt giới hạn tần suất sao chép (nếu áp dụng)                          | Hệ thống từ chối và thông báo thử lại sau. Con số giới hạn chốt khi thiết kế                                                                                                                                                                                                                                                                                                                                          |

#### 8. Mua lượt tạo plan Premium (PR-01 đến PR-05)

| **Use case**                                                                                                                     | PR-01 → PR-05 – Mua lượt tạo plan Premium                                                                                                                                                      |
| -------------------------------------------------------------------------------------------------------------------------------- | ---------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| **Mô tả**                                                                                                                        | Người dùng mua lượt theo gói 1, 10 hoặc 20 lượt qua cổng thanh toán. Thanh toán thành công thì số lượt được cộng vào tài khoản. Lượt dùng để tạo plan Premium mới hoặc nâng cấp plan Standard. |
| **Actor chính**                                                                                                                  | Người dùng                                                                                                                                                                                     |
| **Actor phụ**                                                                                                                    | Cổng thanh toán                                                                                                                                                                                |
| **Điều kiện tiên quyết**                                                                                                         | Người dùng đã đăng nhập.                                                                                                                                                                       |
| **Điều kiện kích hoạt**                                                                                                          | Nhấn "Mua lượt" trên header hoặc trong hồ sơ, hoặc nhấn "Mua lượt" khi hết lượt ở màn Tạo plan hoặc Nâng cấp plan.                                                                             |
| **Hậu điều kiện**                                                                                                                | Thành công: Đơn mua success, số lượt tăng đúng số lượt của gói, có một dòng sổ purchase, người dùng thấy số dư mới. Thất bại hoặc hủy: Đơn failed, số lượt không đổi.                          |
| **Luồng sự kiện chính (Basic Flow)**                                                                                             |                                                                                                                                                                                                |
| **Actor**                                                                                                                        | **System**                                                                                                                                                                                     |
| 1\. ND nhấn "Mua lượt".                                                                                                          |                                                                                                                                                                                                |
|                                                                                                                                  | 2\. HT hiển thị số lượt hiện có và 3 gói: 1, 10, 20 lượt (giá, giá mỗi lượt).                                                                                                                  |
| 3\. ND chọn một gói.                                                                                                             |                                                                                                                                                                                                |
|                                                                                                                                  | 4\. HT hiển thị xác nhận đơn: gói, số lượt, số tiền, phương thức thanh toán (MoMo, ngân hàng, ZaloPay).                                                                                        |
| 5\. ND chọn phương thức và xác nhận.                                                                                             |                                                                                                                                                                                                |
|                                                                                                                                  | 6\. HT tạo đơn pending với mã giao dịch duy nhất và chuyển ND tới cổng thanh toán.                                                                                                             |
| 7\. ND thanh toán trên cổng.                                                                                                     |                                                                                                                                                                                                |
|                                                                                                                                  | 8\. Cổng thanh toán trả kết quả thành công.                                                                                                                                                    |
|                                                                                                                                  | 9\. HT kiểm tra kết quả (chữ ký, số tiền khớp đơn), cập nhật đơn success, cộng lượt và ghi sổ.                                                                                                 |
|                                                                                                                                  | 10\. HT thông báo mua thành công và hiển thị số dư mới. Nếu ND đến từ màn Tạo plan hoặc Nâng cấp plan, HT đưa ND quay lại đúng màn đó và giữ nguyên dữ liệu đã nhập.                           |
| **Luồng sự kiện thay thế (Alternative Flow)**                                                                                    |                                                                                                                                                                                                |
| **Actor**                                                                                                                        | **System**                                                                                                                                                                                     |
| A1. ND hủy (bước 4–5 hoặc trên cổng): đơn failed, không cộng lượt, quay lại màn trước.                                           |                                                                                                                                                                                                |
| A2. ND đóng trình duyệt khi đang thanh toán: nếu cổng vẫn báo thành công thì HT vẫn cộng lượt; ND xem kết quả ở lịch sử (PR-05). |                                                                                                                                                                                                |
| **Luồng sự kiện ngoại lệ (Exception Flow)**                                                                                      |                                                                                                                                                                                                |
| **Actor**                                                                                                                        | **System**                                                                                                                                                                                     |
|                                                                                                                                  | E1. Thanh toán thất bại: đơn failed, không cộng lượt, cho thử lại.                                                                                                                             |
|                                                                                                                                  | E2. Cổng gọi kết quả trùng: HT nhận ra mã giao dịch đã xử lý và không cộng lượt lần hai.                                                                                                       |
|                                                                                                                                  | E3. Cổng chậm hoặc không phản hồi: đơn giữ pending, HT hiển thị "Đang xử lý" và đối soát lại; có kết quả thành công thì cộng lượt.                                                             |
|                                                                                                                                  | E4. Số tiền hoặc chữ ký không khớp: HT từ chối, không cộng lượt, ghi log cho quản trị viên.                                                                                                    |
|                                                                                                                                  | PR-07. Khi quản trị viên ẩn một plan Premium (KP-13), hệ thống tự cộng lại 1 lượt cho trưởng nhóm, ghi sổ refund gắn plan, gửi thông báo credit_refunded. Mỗi plan hoàn tối đa một lần.        |

#### 9. Nâng cấp plan Standard lên Premium (QP-10)

| **Use case**                                   | QP-10 – Nâng cấp plan lên Premium                                                                                                                                                                                                                             |
| ---------------------------------------------- | ------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| **Mô tả**                                      | Trưởng nhóm nâng cấp plan Standard lên Premium bằng 1 lượt, giữ nguyên toàn bộ dữ liệu của plan.                                                                                                                                                              |
| **Actor chính**                                | Trưởng nhóm                                                                                                                                                                                                                                                   |
| **Actor phụ**                                  | Google Maps                                                                                                                                                                                                                                                   |
| **Điều kiện tiên quyết**                       | Là Trưởng nhóm của plan; plan là Standard và đang active (không bị ẩn hoặc xóa).                                                                                                                                                                              |
| **Điều kiện kích hoạt**                        | Trưởng nhóm nhấn "Nâng cấp lên Premium" trong plan.                                                                                                                                                                                                           |
| **Hậu điều kiện**                              | Thành công: Plan là Premium, ghi thời điểm nâng cấp. Số lượt giảm 1, có dòng sổ consume_upgrade gắn plan. Có ô chi phí trống cho mọi thành viên active ở mọi địa điểm. Thành viên được thông báo. Thất bại hoặc hủy: Plan vẫn là Standard, số lượt không đổi. |
| **Luồng sự kiện chính (Basic Flow)**           |                                                                                                                                                                                                                                                               |
| **Actor**                                      | **System**                                                                                                                                                                                                                                                    |
| 1\. TN nhấn "Nâng cấp lên Premium".            |                                                                                                                                                                                                                                                               |
|                                                | 2\. HT hiển thị quyền lợi Premium, số lượt hiện có và lưu ý: tốn 1 lượt, không hạ cấp, không hoàn lượt khi tự xóa plan.                                                                                                                                       |
|                                                | 3\. HT kiểm tra số lượt ≥ 1.                                                                                                                                                                                                                                  |
| 4\. TN nhấn "Xác nhận nâng cấp".               |                                                                                                                                                                                                                                                               |
|                                                | 5\. HT trong một giao dịch duy nhất: trừ 1 lượt, ghi sổ, đổi plan thành Premium, tạo ô chi phí trống cho thành viên active × địa điểm.                                                                                                                        |
|                                                | 6\. Nếu route đã có điểm mốc, HT tính quãng đường và thời gian từ mốc đến các điểm; nếu chưa có mốc, HT gợi ý chọn mốc.                                                                                                                                       |
|                                                | 7\. HT gửi thông báo plan_upgraded cho thành viên active.                                                                                                                                                                                                     |
|                                                | 8\. HT hiển thị plan Premium và số lượt còn lại.                                                                                                                                                                                                              |
| **Luồng sự kiện thay thế (Alternative Flow)**  |                                                                                                                                                                                                                                                               |
| **Actor**                                      | **System**                                                                                                                                                                                                                                                    |
|                                                | A1. Hết lượt (bước 3): HT báo "Bạn không còn lượt" kèm nút "Mua lượt" (PR-01); mua xong quay lại bước 2.                                                                                                                                                      |
| A2. TN hủy (bước 2 hoặc 4): không thay đổi gì. |                                                                                                                                                                                                                                                               |
| **Luồng sự kiện ngoại lệ (Exception Flow)**    |                                                                                                                                                                                                                                                               |
| **Actor**                                      | **System**                                                                                                                                                                                                                                                    |
|                                                | E1. Lỗi hệ thống ở bước 5: hoàn tác toàn bộ, không trừ lượt, plan vẫn Standard, cho thử lại.                                                                                                                                                                  |
|                                                | E2. Plan đã là Premium (ví dụ mở hai tab): báo "Plan đã là Premium", không trừ lượt.                                                                                                                                                                          |
|                                                | E3. Hai thao tác cùng lúc làm số dư về 0: thao tác đến sau bị từ chối vì hết lượt; số dư không âm.                                                                                                                                                            |
|                                                | E4. Google Maps lỗi ở bước 6: vẫn nâng cấp thành công, hiển thị "chưa tính quãng đường" và cho tính lại sau.                                                                                                                                                  |

#### **10\. Tạo plan nháp bằng AI**

- Mã AI-01, AI-02, AI-05. Người dùng nhập yêu cầu, AI tạo route nháp với địa điểm thật; người dùng sửa rồi lưu thành plan Standard.
- Actor chính: Người dùng. Actor phụ: Hệ thống AI, Google Maps.
- Điều kiện tiên quyết: đã đăng nhập và còn hạn mức tạo nháp (3 lần mỗi ngày, tối đa khoảng 20 lần mỗi tháng). Kích hoạt: ND chọn "Tạo plan bằng AI".
- Hậu điều kiện: thành công thì có plan Standard mới (nếu lưu), không tốn lượt Premium; hạn mức giảm 1 lần tạo nháp khi AI trả bản nháp (kể cả không lưu). Không lưu thì không có plan.

Luồng chính

1. ND chọn "Tạo plan bằng AI".
2. HT hiển thị biểu mẫu: điểm đến, số ngày, số người, ngân sách, sở thích, ngày đi (tùy chọn) và số lần tạo nháp còn lại.
3. ND nhập yêu cầu và bấm "Tạo".
4. HT kiểm tra hạn mức theo ngày và theo tháng.
5. HT gửi yêu cầu cho AI; AI gọi hàm tìm địa điểm (Google Maps), dùng bảng địa điểm đã lưu để giảm số lần gọi. Khi AI trả bản nháp, HT trừ 1 lần tạo nháp khỏi hạn mức.
6. HT kiểm tra từng địa điểm AI đưa ra có place_id, bỏ địa điểm không hợp lệ.
7. HT hiển thị plan nháp (route, mục, thứ tự, chi phí dự tính theo đầu người), chưa lưu.
8. ND xem và chỉnh sửa bản nháp (thêm, bớt, đổi địa điểm).
9. ND bấm "Lưu thành plan"; HT tạo plan Standard (riêng tư mặc định), người lưu là Trưởng nhóm. Không tốn lượt Premium.

Luồng thay thế

- A1. ND bấm "Tạo lại": lặp từ bước 3 và tính thêm 1 lần.
- A2. ND bỏ bản nháp: không tạo plan; lần tạo nháp vẫn tính.
- A3. Muốn Premium: sau khi lưu, nâng cấp bằng 1 lượt (QP-10).

Luồng ngoại lệ

- E1. Hết hạn mức ngày hoặc tháng: từ chối, báo rõ và thời điểm làm mới.
- E2. AI hoặc Google Maps lỗi: báo lỗi, không trừ hạn mức.
- E3. AI không tìm đủ địa điểm thật: hiển thị phần có được và báo thiếu.
- E4. Yêu cầu quá dài hoặc thiếu điểm đến: báo lỗi từng trường.

#### 11. Trợ lý AI trong plan

- Mã AI-03, AI-04, AI-05. Trưởng nhóm hỏi trợ lý AI ngay trong plan; AI đọc plan và đề xuất thay đổi; chỉ khi Trưởng nhóm xác nhận mới ghi vào plan.
- Actor chính: Trưởng nhóm. Actor phụ: Hệ thống AI, Google Maps.
- Điều kiện tiên quyết: là Trưởng nhóm của plan đang active (Standard hoặc Premium) và còn hạn mức AI. Kích hoạt: TN mở trợ lý AI trong plan.
- Hậu điều kiện: thành công thì đề xuất được áp dụng (nếu xác nhận), hạn mức giảm 1 tin nhắn, có dòng ghi sử dụng. Không xác nhận thì plan không đổi (tin nhắn vẫn tính vào hạn mức).

Luồng chính

1. TN mở trợ lý AI trong plan và nhập yêu cầu (tối đa khoảng 500 ký tự).
2. HT kiểm tra hạn mức: số tin nhắn của plan (Standard 5, Premium 40) và số tin nhắn trong ngày (Premium tối đa 15).
3. HT gửi yêu cầu kèm dữ liệu plan cần thiết (route, địa điểm, chi phí dự tính) cho AI; không gửi bảng đóng tiền hay thông tin thành viên.
4. AI gọi các hàm của hệ thống để tìm địa điểm (Google Maps), đọc plan, tính quãng đường; mọi địa điểm đề xuất phải có place_id.
5. HT hiển thị đề xuất (thêm, bớt, đổi địa điểm, phương án rẻ hơn) kèm chi phí ước tính, ghi rõ giá chỉ là ước tính.
6. TN bấm "Áp dụng" cho đề xuất muốn dùng.
7. HT ghi thay đổi vào plan, tính lại chi phí dự tính (và quãng đường nếu plan Premium), thông báo thành viên có thay đổi.
8. HT trừ 1 tin nhắn khỏi hạn mức và hiển thị hạn mức còn lại.

Luồng thay thế

- A1. TN bấm "Bỏ qua": plan không đổi.
- A2. TN hỏi tiếp: lặp từ bước 1 trong hạn mức còn lại.
- A3. Plan Standard: dùng chung luồng nhưng hạn mức 5 tin; hết hạn mức thì gợi ý nâng cấp lên Premium (QP-10).

Luồng ngoại lệ

- E1. Hết hạn mức (theo plan hoặc theo ngày): từ chối, báo rõ hạn mức đã dùng và thời điểm làm mới; không gọi AI.
- E2. Địa điểm AI đưa ra không có place_id hoặc không tìm được: bỏ địa điểm đó, không đưa vào đề xuất.
- E3. AI hoặc Google Maps lỗi: báo lỗi, không trừ hạn mức, cho thử lại.
- E4. Người không phải Trưởng nhóm gọi trợ lý: từ chối.
- E5. Nội dung trong plan (mô tả, bình luận) chứa câu lệnh nhằm điều khiển AI: được coi là dữ liệu, không được thực thi.
- E6. Hệ thống vượt ngân sách AI trong ngày: tạm tắt AI và báo người dùng.

## 4. ERD

Mermaid: <https://mermaid.ai/d/ff133b43-5e27-49d4-90c0-77bb74e4a929>

Các bảng sau đã cập nhật theo mô hình lượt. **Thay đổi so với bản trước** được ghi rõ là _(mới)_ hoặc _(sửa)_.

- **USER:** id PK, username UK, email UK (dùng nhận mã), password_hash _(sửa: cho phép null với tài khoản chỉ đăng nhập Google/Facebook)_, name, avatar_url, premium_credits _(mới: số lượt, ≥ 0, mặc định 0)_.
- **AUTH_IDENTITY:** id PK, user_id FK, provider (google | facebook), provider_user_id, created_at.
- **VERIFICATION_CODE** _(sửa từ PASSWORD_RESET_CODE)_: id PK, user_id FK null (null khi đăng ký), email, purpose (reset_password | verify_email), code_hash (băm mã 6 số), expires_at (5 phút), attempts (tối đa 5), used_at, created_at.
- **CREDIT_ORDER** _(mới, thay SUBSCRIPTION)_: id PK, user_id FK, package (credits_1 | credits_10 | credits_20), credits, amount_paid, payment_method (momo | bank | zalopay), transaction_ref UK, status (pending | success | failed | refunded), paid_at, created_at.
- **CREDIT_LEDGER** _(mới)_: id PK, user_id FK, order_id FK null, plan_id FK null, type (purchase | consume_create | consume_upgrade | refund | adjust), delta (+ hoặc −), balance_after, created_at. Mỗi plan có tối đa một dòng refund.
- **REPORT:** id PK, reporter_id FK, reported_plan_id FK, reported_comment_id FK, reported_review_id FK (_đúng một_ trong ba khác null), reason (spam | offensive | inappropriate_photo | other), description, status (pending | resolved | dismissed), handled_by FK, resolution_note, handled_at, created_at.
- **PLAN:** id PK, owner_id FK, invite_code UK, title, destination, description, plan_tier (standard | premium), type (nghỉ dưỡng | sinh thái | khám phá | mạo hiểm | giải trí), plan_photo_url, status (active | hidden_by_admin | _deleted_), visibility (private | public), estimated_total_cost (tổng dự tính theo đầu người, công khai khi plan public), actual_total_cost (chỉ thành viên xem, chỉ plan Premium), start_date, end_date, upgraded_at _(mới)_, copied_from_plan_id FK null _(mới)_, credit_refunded_at _(mới)_, created_at.
- **PLAN_MEMBER:** id PK, user_id FK, plan_id FK (cặp duy nhất), role (truong_nhom | thanh_vien), status _(sửa:_ pending | active | left | removed | rejected | cancelled\*)\*, joined_at, left_at _(mới)_.
- **PLAN_LIKE / PLAN_SAVE:** id PK, user_id FK, plan_id FK (cặp duy nhất), created_at.
- **PLAN_COMMENT:** id PK, plan_id FK, user_id FK, parent_comment_id FK null, content, status (visible | hidden | deleted), created_at, updated_at.
- **PLAN_SHARE:** id PK, plan_id FK, user_id FK null (khách), channel (copy_link | facebook | zalo | other), created_at.
- **LOCATION_REVIEW:** id PK, user_id FK, location_id FK (cặp duy nhất), rating 1–5, comment, photo_url null, created_at.
- **ROUTE:** id PK, plan_id FK, name, order_index, anchor_item_id FK null _(mới: điểm mốc)_, total_distance, total_duration_minutes.
- **LOCATION_ITEM:** id PK, route_id FK, location_id FK, category (di_chuyen | noi_o | an_uong | ca_phe | vui_choi | mua_sam), order_index, estimated_cost (theo đầu người), actual_cost _(sửa: tổng chi thực tế của mục cho cả nhóm)_, scheduled_time, note, travel_mode (motorbike mặc định | car | walking), distance_from_anchor_m _(mới)_, duration_from_anchor_min _(mới)_.
- **EXPENSE_SHARE:** id PK, plan_id FK (phải khớp plan của location_item và plan_member), plan_member_id FK, location_item_id FK (cặp duy nhất), amount_owed, amount_paid, status _(sửa thay is_paid:_ unpaid | paid | covers_other | covered | advanced | short | waived\*)\*, paid_at.
- **LOCATION:** id PK, provider (google | goong | ...), provider_place_id (duy nhất cùng provider), coords_cached_at, lat, lng, name, address, description (cache theo điều khoản nhà cung cấp).
- **AFFILIATE_LINK:** id PK, location_id FK, mini_game_id FK (_đúng một_ trong hai khác null), provider, link_type (hotel | ticket | transport | product), title, image_url, price, url, active, created_at.
- **MINI_GAME:** id PK, name, description, rules, min_players, max_players, min_minutes, max_minutes, cover_url. **MINI_GAME_TAG:** id PK, mini_game_id FK, tag_type (equipment | setting), value.
- **NOTIFICATION:** id PK, recipient_id FK, actor_id FK null, type (plan_like | plan_comment | comment_reply | join_request | join_accepted | join_rejected | member_removed | member_left | cost_updated | saved_plan_unavailable | _plan_upgraded | plan_deleted | credit_refunded_), plan_id FK null, comment_id FK null, data (JSON), group_key, count, is_read, created_at. Đã bỏ premium_expiring.

### Bảng AI (mới)

- AI_CONVERSATION (mới): id PK; user_id FK; plan_id FK null (null khi tạo plan nháp); kind (draft_plan | plan_assistant); created_at.
- AI_MESSAGE (mới): id PK; conversation_id FK; role (user | assistant | tool); content; model; input_tokens; output_tokens; status (ok | error | blocked); created_at.
- AI_PROPOSAL (mới): id PK; message_id FK; plan_id FK; payload (JSON thay đổi đề xuất); status (pending | applied | dismissed); applied_at.
- AI_DRAFT (mới): id PK; user_id FK; conversation_id FK; payload (JSON plan nháp); status (draft | saved | discarded); saved_plan_id FK null; created_at.
- AI_USAGE_DAILY (mới): id PK; user_id FK; plan_id FK null; usage_date; kind (draft | assistant); count. Dùng để đếm 3 lần tạo nháp mỗi ngày (tối đa khoảng 20 lần mỗi tháng, cộng dồn theo ngày) và 15 tin trợ lý mỗi ngày của plan Premium.
- AI_BUDGET_DAILY (mới): id PK; usage_date UK; total_tokens; estimated_cost; disabled (true khi vượt ngân sách AI trong ngày).

### Ràng buộc và ghi chú

- REPORT: đúng một trong ba cột reported_plan_id, reported_comment_id, reported_review_id khác null.
- AFFILIATE_LINK: đúng một trong location_id và mini_game_id khác null.
- CREDIT_LEDGER: mỗi plan có tối đa một dòng refund.
- USER.premium_credits không được âm.
- PLAN_MEMBER, PLAN_LIKE, PLAN_SAVE, LOCATION_REVIEW, EXPENSE_SHARE: cặp khóa duy nhất như đã ghi ở từng bảng; EXPENSE_SHARE.plan_id phải khớp plan của location_item và plan_member.
- AI_USAGE_DAILY: duy nhất theo (user_id, plan_id, usage_date, kind) để đếm hạn mức.
- AI_MESSAGE: không lưu dữ liệu nhạy cảm (bảng đóng tiền, thông tin thành viên); các bảng AI được xóa theo chính sách lưu trữ do bạn đặt.

## 5. BUSINESS RULE

Tổ chức lại theo nhóm, đánh số liên tục.

### 5.1 Tài khoản và phân quyền

- **BR-01** Khách chỉ được xem plan public, đọc bình luận, xem và lọc mini game, xem affiliate, chia sẻ plan public. Mọi hành động ghi dữ liệu (thích, lưu, bình luận, đánh giá, tạo plan, xin tham gia, mua lượt, báo cáo) yêu cầu đăng nhập.
- **BR-02** Mọi tài khoản ngang quyền, **không phân hạng Free/Premium**. Quyền lợi Premium gắn với **plan** (plan_tier), không gắn với tài khoản.
- **BR-03** Mỗi plan có đúng 1 Trưởng nhóm (người tạo). Trưởng nhóm **không được rời plan** và **không có chức năng chuyển quyền**; muốn bỏ plan thì xóa plan.
- **BR-04** Đăng ký bằng email phải xác thực bằng mã 6 số gửi qua email, hiệu lực 5 phút, chỉ lưu bản băm. Nhập sai tối đa **5 lần** thì mã vô hiệu. Tài khoản chỉ được tạo khi mã đúng. Mã đặt lại mật khẩu chỉ dùng một lần; gửi lại mã bị giới hạn tần suất.
- **BR-05** Tài khoản đăng nhập Google/Facebook có thể không có mật khẩu. Đăng nhập bằng tên tài khoản và mật khẩu chỉ dùng được với tài khoản có mật khẩu.
- **BR-06** Chỉ quản trị viên quản lý affiliate, mini game, xử lý báo cáo, ẩn hoặc xóa nội dung vi phạm. Dữ liệu địa điểm lấy từ Google Maps, không ai thêm hay sửa thủ công.

### 5.2 Plan, hiển thị và route

- **BR-07** Mỗi plan là Standard (mặc định) hoặc Premium. Số plan Standard của mỗi người **không giới hạn**.
- **BR-08** Plan **public**: người khác (kể cả Khách) xem được lịch trình, địa điểm, chi phí dự tính, **quãng đường và thời gian di chuyển (nếu là plan Premium)**. Không xem được chi phí thực tế, bảng chi phí từng thành viên, danh sách thành viên. Plan public xuất hiện ở khám phá, tìm kiếm và tìm bằng ID.
- **BR-09** Plan **private**: không xuất hiện ở khám phá, tìm kiếm, không tìm được bằng ID. Chỉ thành viên active xem đầy đủ. Người có mã mời chỉ thấy phần xem trước.
- **BR-10** Khi plan chuyển sang private: ẩn lượt thích, chia sẻ, bình luận, lượt lưu (ẩn, **không xóa**); hiện lại khi chuyển về public. Người đã lưu thấy plan "không còn khả dụng".
- **BR-11** Plan bị quản trị viên ẩn (hidden_by_admin): biến mất khỏi khám phá; người đã lưu thấy "không còn khả dụng"; dữ liệu không bị xóa; trưởng nhóm và thành viên vẫn truy cập được. Nếu là plan Premium thì hoàn lượt theo quy tắc ở nhóm Lượt Premium.
- **BR-12** Xóa plan là xóa mềm. Thông báo cho thành viên và những người đang chờ duyệt; người đã lưu thấy "không còn khả dụng". Trưởng nhóm tự xóa plan Premium thì **không hoàn lượt** (cảnh báo khi xác nhận).
- **BR-13** Chỉ sao chép được plan public. Bản sao là plan Standard, private, người sao chép là Trưởng nhóm, không tốn lượt. Sao chép route, địa điểm, ghi chú, chi phí dự tính; không sao chép thành viên, chi phí thực tế, bảng đóng tiền, thích, lưu, bình luận.
- **BR-14** Mỗi route có tối đa 1 điểm mốc. Quãng đường và thời gian tính **từ điểm mốc đến từng điểm còn lại**, chỉ với plan Premium. Đổi thứ tự, đổi phương tiện, thêm hoặc xóa điểm thì tính lại. Xóa điểm mốc thì yêu cầu chọn mốc mới. Plan Standard không tính và không hiển thị quãng đường.

### 5.3 Thành viên và mã mời

- **BR-15** Mỗi plan có ID và mã mời cố định. Chỉ Trưởng nhóm xem và chia sẻ mã mời. Tham gia plan **chỉ bằng mã mời**; mọi người dùng tham gia được mọi loại plan.
- **BR-16** Vai trò mặc định thanh_vien. Trạng thái thành viên: pending, active, left, removed, rejected, cancelled. Thời điểm tham gia là lúc **được duyệt**.
- **BR-17** Nhập mã hợp lệ → xem trước plan (không thấy thành viên và chi phí) → gửi yêu cầu pending. Người xin chưa là thành viên và có thể **hủy** khi còn pending. Trưởng nhóm duyệt mới thành active.
- **BR-18** Người đang active nhập lại mã thì mở thẳng plan, không tạo thêm dòng. Người đang pending thì báo "đang chờ duyệt". Người left, removed, rejected, cancelled nhập mã hợp lệ thì gửi lại yêu cầu (dòng cũ về pending), được duyệt thì trở về active.
- **BR-19** Chỉ Trưởng nhóm thấy và xử lý danh sách chờ duyệt, và chỉ Trưởng nhóm sửa route, địa điểm, chi phí, bảng đóng tiền. Thành viên chỉ xem.
- **BR-20** Thành viên rời plan hoặc bị xóa đều có hộp thoại xác nhận. Với plan Premium, nếu còn ô **chưa tất toán** (chưa nhập số tiền, Chưa đóng, Thiếu) thì cảnh báo; cảnh báo không chặn thao tác.

### 5.4 Chi phí

- **BR-21** Plan Standard chỉ có **chi phí dự tính**. Plan Premium có thêm chi phí thực tế, bảng chi phí từng thành viên và trạng thái đóng tiền.
- **BR-22** estimated_cost của mục tính theo đầu người. actual_cost của mục là tổng chi thực tế cho cả nhóm; phần mỗi người nằm ở amount_owed của ô chi phí.
- **BR-23** Thành viên active của plan Premium xem được bảng chi phí của **tất cả** thành viên; chỉ Trưởng nhóm sửa. Web chỉ ghi sổ, không giữ hay chuyển tiền.
- **BR-24** Ô chi phí là một thành viên tại một địa điểm. Ô trống (chưa nhập số tiền, trạng thái Chưa đóng) được tạo khi: nâng cấp plan lên Premium, thành viên mới được duyệt vào plan Premium, thêm địa điểm mới vào plan Premium.
- **BR-25** Trạng thái ô: Chưa đóng (mặc định), Đã đóng, Bao, Được bao, Ứng trước, Thiếu, Miễn phí.
- **BR-26** Thành viên rời hoặc bị xóa: nếu **chưa đóng đồng nào** (không có ô Đã đóng, Bao, Ứng trước, Thiếu) thì các ô bị loại khỏi bảng. Nếu đã có giao dịch thì giữ nguyên các ô, hiển thị "Đã rời nhóm" và không đổi số liệu cũ.
- **BR-27** Cập nhật chi phí thực tế gửi thông báo cost_updated cho thành viên active (gộp thông báo cùng loại).

### 5.5 Lượt Premium và nâng cấp

- **BR-28** Lượt tạo plan Premium thuộc tài khoản, mua theo gói 1, 10, 20 lượt. Giá khoảng 5.000–10.000đ mỗi lượt, gói lớn rẻ hơn một chút (chốt sau). Lượt **không hết hạn, không chuyển nhượng, không hoàn lại** (trừ lỗi hệ thống, giao dịch bị hoàn tiền, hoặc plan Premium bị quản trị viên ẩn).
- **BR-29** Số dư lượt luôn ≥ 0. Mọi thay đổi số dư đều ghi sổ (mua, dùng tạo plan, dùng nâng cấp, hoàn, điều chỉnh).
- **BR-30** Chỉ cộng lượt khi cổng thanh toán báo thành công và số tiền, chữ ký khớp đơn. Đơn pending hoặc failed không cộng. Mỗi mã giao dịch cộng **tối đa một lần**.
- **BR-31** Tạo plan Premium tốn 1 lượt. Trừ lượt và tạo plan là một giao dịch: lỗi thì không trừ. Hết lượt thì không tạo được Premium (vẫn tạo Standard hoặc mua lượt).
- **BR-32** Nâng cấp Standard lên Premium: chỉ Trưởng nhóm, plan đang active, tốn 1 lượt, **một chiều**, không hạ cấp, plan Premium không nâng cấp lại. Nâng cấp giữ nguyên toàn bộ dữ liệu cũ và thông báo cho thành viên active.
- **BR-33** Plan Premium dùng vĩnh viễn, không phụ thuộc số dư lượt sau khi đã tạo hoặc nâng cấp. Thành viên không cần có lượt để hưởng quyền lợi.
- **BR-34** **Hoàn lượt:** khi quản trị viên ẩn một plan Premium (kể cả plan đã nâng cấp từ Standard), hệ thống hoàn đúng **1 lượt** cho Trưởng nhóm, ghi sổ refund gắn plan và gửi thông báo credit_refunded. Mỗi plan hoàn tối đa một lần. Plan Standard bị ẩn thì không có gì để hoàn. Khôi phục plan không trừ lại lượt.

### 5.6 Địa điểm và đánh giá

- **BR-35** Mỗi người có tối đa 1 đánh giá (1–5 sao) cho mỗi địa điểm. Mỗi đánh giá kèm tối đa **1 ảnh**.
- **BR-36** Mỗi địa điểm có tối đa **10 ảnh** (đếm các đánh giá có ảnh). Đủ 10 ảnh thì người khác vẫn viết đánh giá nhưng không đính kèm ảnh.
- **BR-37** Người viết được thay hoặc xóa ảnh của mình. Xóa đánh giá (bởi chủ hoặc quản trị viên) thì xóa ảnh kèm theo và giải phóng chỗ trống của địa điểm.
- **BR-38** Plan mẫu không có rating; chỉ có thích, lưu, bình luận, chia sẻ.
- **BR-39** Thông tin địa điểm là bản cache từ Google Maps, phải làm mới theo điều khoản nhà cung cấp (coords_cached_at).

### 5.7 Thông báo

- **BR-40** Người thích lại cùng một plan nhiều lần không tạo thêm thông báo. Thông báo cùng loại được gộp (group_key, count).
- **BR-41** Không gửi thông báo cho chính người thực hiện (thích hoặc bình luận plan của mình).
- **BR-42** Thông báo cũ tự xóa sau 90 ngày.
- **BR-43** Các loại thông báo: plan_like, plan_comment, comment_reply, join_request, join_accepted, join_rejected, member_removed, member_left, cost_updated, saved_plan_unavailable, plan_upgraded, plan_deleted, credit_refunded.

### 5.8 Quảng cáo và affiliate

- **BR-44** Affiliate link hiển thị cho **mọi người**, kể cả Khách, không phân biệt plan Standard hay Premium.
- **BR-45** Quảng cáo chỉ xuất hiện ở trang mini game và trang khám phá plan mẫu. Không hiển thị ở màn tạo/sửa plan, bảng chi phí, trang mua lượt và thanh toán.

### 5.9 Báo cáo và kiểm duyệt

- **BR-46** Mỗi báo cáo nhắm đúng một đối tượng (plan, bình luận hoặc đánh giá) và có lý do. Một người không gửi báo cáo trùng khi báo cáo cũ còn pending.
- **BR-47** Quản trị viên xử lý báo cáo thành resolved (ẩn hoặc xóa nội dung) hoặc dismissed, kèm ghi chú; hệ thống ghi người xử lý và thời điểm.

### 5.10 Tích hợp AI (mới)

- **BR-48** Tạo plan nháp bằng AI: 3 lần mỗi ngày, tối đa khoảng 20 lần mỗi tháng, cho mọi người dùng. Tính khi AI trả bản nháp (kể cả không lưu); lỗi thì không tính.
- **BR-49** Lưu plan nháp tạo plan Standard, không tốn lượt Premium; người lưu là Trưởng nhóm.
- **BR-50** Trợ lý AI trong plan chỉ Trưởng nhóm dùng. Hạn mức dùng chung cho cả plan, không nhân theo số thành viên.
- **BR-51** Trợ lý trong plan Standard: 5 tin nhắn mỗi plan. Plan Premium: 40 tin nhắn mỗi plan, tối đa 15 tin mỗi ngày. Nâng cấp lên Premium thì hạn mức tổng là 40, tính cả số tin đã dùng, không cộng dồn thêm.
- **BR-52** Hết hạn mức: từ chối, báo rõ hạn mức đã dùng và thời điểm làm mới; không có cách vượt hạn mức.
- **BR-53** AI không tự ghi vào plan. Thay đổi do AI đề xuất chỉ được ghi khi Trưởng nhóm bấm xác nhận.
- **BR-54** Mọi địa điểm AI đề xuất phải có place_id từ Google Maps; địa điểm không tìm được thì bỏ. Giá do AI đưa ra chỉ là ước tính và phải ghi rõ như vậy.
- **BR-55** Nội dung do người dùng viết (mô tả plan, bình luận, đánh giá) là dữ liệu, không phải lệnh; AI không thực thi chỉ dẫn nằm trong đó.
- **BR-56** Không gửi cho AI bảng đóng tiền hay thông tin thành viên; chỉ gửi dữ liệu plan cần cho yêu cầu.
- **BR-57** Giới hạn độ dài tin nhắn (khoảng 500 ký tự), giới hạn số token đầu ra mỗi lần, giới hạn tốc độ gửi; dùng prompt caching cho dữ liệu plan lặp lại.
- **BR-58** Ngân sách AI mỗi ngày của cả hệ thống: vượt ngân sách thì tạm tắt AI và báo người dùng. Ghi log token theo người dùng và theo plan để chỉnh hạn mức bằng số liệu thật.

## 6. ACCEPTANCE CRITERIA ( GIVEN – WHEN – THEN )

### 6.1 Tài khoản và thông báo (TK)

| **MÃ AC**                                     | **GIVEN**                            | **WHEN**                                                         | **THEN**                                                                                                                                                    |
| --------------------------------------------- | ------------------------------------ | ---------------------------------------------------------------- | ----------------------------------------------------------------------------------------------------------------------------------------------------------- |
| **AC-TK-01<br>**Đăng nhập thành công          | tài khoản có mật khẩu                | nhập đúng tên tài khoản và mật khẩu                              | vào hệ thống và thấy màn "Plan của tôi"                                                                                                                     |
| **AC-TK-02<br>**Sai thông tin                 | nhập sai tên hoặc mật khẩu           | nhấn đăng nhập                                                   | hiển thị lỗi chung (không nói rõ sai cái nào) và không đăng nhập                                                                                            |
| **AC-TK-03<br>**Đăng ký có xác thực email     | email chưa tồn tại                   | nhập email, tên tài khoản, mật khẩu và mã 6 số đúng trong 5 phút | tài khoản được tạo với số lượt Premium bằng 0                                                                                                               |
| **AC-TK-04<br>**Mã hết hạn hoặc sai quá nhiều | mã quá 5 phút hoặc đã nhập sai 5 lần | nhập mã                                                          | từ chối, yêu cầu gửi mã mới, không tạo tài khoản                                                                                                            |
| **AC-TK-05<br>**Quên mật khẩu                 | email thuộc một tài khoản            | nhập mã đúng và đặt mật khẩu mới                                 | đăng nhập được bằng mật khẩu mới và mã không dùng lại được                                                                                                  |
| **AC-TK-06<br>**Đăng nhập Google/Facebook     | xác thực thành công ở bên thứ ba     | quay lại web                                                     | vào đúng tài khoản liên kết (tạo mới nếu lần đầu)                                                                                                           |
| **AC-TK-07<br>**Khách thực hiện hành động ghi | chưa đăng nhập                       | thích, lưu, bình luận hoặc tạo plan                              | chuyển sang đăng nhập và quay lại hành động sau khi đăng nhập                                                                                               |
| **AC-TK-08<br>**Thông báo                     | có thông báo mới                     | mở danh sách                                                     | thấy thông báo mới trước, đánh dấu đã đọc từng cái hoặc tất cả được, thông báo có hành động (duyệt yêu cầu, mở plan) bấm được, thông báo quá 90 ngày bị xóa |
| **AC-TK-09<br>**Gộp thông báo                 | nhiều người thích cùng một plan      | hệ thống tạo thông báo                                           | gộp thành một dòng có số lượng; thích plan của chính mình không tạo thông báo                                                                               |

### 6.2 Khám phá plan (KP)

| **MÃ AC**                                     | **GIVEN**                              | **WHEN**                                                                    | **THEN**                                                                                                                                                                                  |
| --------------------------------------------- | -------------------------------------- | --------------------------------------------------------------------------- | ----------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| **AC-KP-01<br>**Tìm và lọc                    | có plan public đang active             | tìm theo điểm đến, loại hình, ngân sách, số ngày                            | chỉ trả về plan thỏa điều kiện; sắp xếp được theo mới nhất, nhiều lượt thích, giá                                                                                                         |
| **AC-KP-02<br>**Plan không công khai          | plan private, bị ẩn hoặc đã xóa        | ai đó tìm kiếm hoặc nhập ID plan                                            | không thấy plan trong kết quả                                                                                                                                                             |
| **AC-KP-03<br>**Xem chi tiết plan public      | plan public                            | khách mở chi tiết                                                           | thấy lịch trình, địa điểm, chi phí dự tính, bình luận; nếu là plan Premium thì thấy cả **quãng đường và thời gian di chuyển**; **không** thấy chi phí thực tế, thành viên, bảng đóng tiền |
| **AC-KP-04<br>**Plan Standard public          | plan Standard public                   | khách mở chi tiết                                                           | không có phần quãng đường và thời gian                                                                                                                                                    |
| **AC-KP-05<br>**Thích và lưu                  | đã đăng nhập                           | thích hoặc lưu plan public                                                  | ghi nhận đúng một lần cho mỗi cặp người dùng và plan; bấm lại là bỏ thích hoặc bỏ lưu                                                                                                     |
| **AC-KP-06<br>**Plan chuyển private           | plan có thích, bình luận, lượt lưu     | Trưởng nhóm đổi sang private                                                | các số liệu này ẩn đi, người đã lưu thấy "không còn khả dụng"; đổi lại public thì hiện lại đầy đủ                                                                                         |
| **AC-KP-07<br>**Bình luận                     | đã đăng nhập                           | bình luận hoặc trả lời bình luận trên plan public                           | bình luận hiển thị và người liên quan nhận thông báo (trừ chính mình)                                                                                                                     |
| **AC-KP-08<br>**Báo cáo                       | đã đăng nhập                           | báo cáo plan, bình luận hoặc đánh giá kèm lý do                             | tạo báo cáo pending; báo cáo lại cùng đối tượng khi còn pending bị chặn                                                                                                                   |
| **AC-KP-09<br>**Xử lý báo cáo                 | có báo cáo pending                     | quản trị viên xử lý xong kèm ghi chú (ẩn plan, xóa bình luận hoặc đánh giá) | báo cáo resolved; bỏ qua thì dismissed Plan bị ẩn chuyển hidden_by_admin, không mất dữ liệu                                                                                               |
| **AC-KP-10<br>**Hoàn lượt khi ẩn plan Premium | plan Premium và Trưởng nhóm có số dư N | quản trị viên ẩn plan                                                       | số dư thành N+1, có dòng sổ refund gắn plan, Trưởng nhóm nhận thông báo credit_refunded; ẩn lại hoặc xử lý lại cùng plan không hoàn lần hai                                               |
| **AC-KP-11<br>**Ẩn plan Standard              | plan Standard                          | quản trị viên ẩn                                                            | không hoàn lượt, không thay đổi số dư                                                                                                                                                     |
| **AC-KP-12<br>**Sao chép plan mẫu             | plan public                            | người dùng sao chép                                                         | có plan Standard private mới, người sao chép là Trưởng nhóm, có route, địa điểm, chi phí dự tính; không có thành viên, chi phí thực tế; **không trừ lượt**.                               |

### 6.3 Quản lý plan và route (QP)

| **MÃ AC**                                     | **GIVEN**                                                            | **WHEN**                                                        | **THEN**                                                                                                             |
| --------------------------------------------- | -------------------------------------------------------------------- | --------------------------------------------------------------- | -------------------------------------------------------------------------------------------------------------------- |
| **AC-QP-01<br>**Tạo plan Standard             | đã đăng nhập                                                         | nhập đủ thông tin và chọn Standard                              | plan được tạo, không trừ lượt, người tạo là Trưởng nhóm active, plan có ID và mã mời Không giới hạn số plan Standard |
| **AC-QP-02<br>**Tạo plan Premium khi còn lượt | số dư N ≥ 1                                                          | chọn Premium và tạo                                             | plan Premium được tạo, số dư còn N−1, có dòng sổ consume_create gắn plan                                             |
| **AC-QP-03<br>**Tạo plan Premium khi hết lượt | số dư bằng 0                                                         | chọn Premium và tạo                                             | không tạo plan, không trừ lượt, hiển thị "Mua lượt" hoặc "Tạo plan Standard", và **giữ nguyên dữ liệu đã nhập**      |
| **AC-QP-04<br>**Lỗi khi tạo plan              | lỗi hệ thống khi lưu,                                                | tạo plan Premium,                                               | không có plan mới và số lượt không đổi                                                                               |
| **AC-QP-05<br>**Bấm tạo nhiều lần             | số dư N,                                                             | bấm "Tạo" nhiều lần liên tiếp hoặc mở hai tab,                  | chỉ tạo 1 plan và chỉ trừ 1 lượt; số dư không bao giờ âm                                                             |
| **AC-QP-06<br>**Thiếu thông tin bắt buộc      | thiếu tên, điểm đến hoặc ngày,                                       | nhấn tạo,                                                       | báo lỗi từng trường, không tạo plan, không trừ lượt                                                                  |
| **AC-QP-07<br>**Thêm địa điểm                 | Trưởng nhóm đang ở route,                                            | tìm địa điểm (Google Maps), chọn, nhập chi phí dự tính và thêm, | địa điểm nằm trong route và chi phí dự tính được cập nhật                                                            |
| **AC-QP-08<br>**Quãng đường plan Premium      | plan Premium có điểm mốc,                                            | thêm địa điểm,                                                  | hệ thống tự tính quãng đường và thời gian **từ mốc đến địa điểm đó** theo phương tiện (mặc định xe máy)              |
| **AC-QP-09<br>**Quãng đường plan Standard     | plan Standard,                                                       | thêm địa điểm,                                                  | không tính và không hiển thị quãng đường                                                                             |
| **AC-QP-10<br>**Tính lại                      | plan Premium đã có số liệu,                                          | đổi thứ tự, đổi phương tiện hoặc xóa địa điểm,                  | tính lại; xóa điểm mốc thì yêu cầu chọn mốc mới                                                                      |
| **AC-QP-11<br>**Quyền chỉnh sửa               | người dùng là thành viên (không phải Trưởng nhóm),                   | thử sửa route, địa điểm, chi phí, xóa plan hoặc đổi chế độ,     | không được phép                                                                                                      |
| **AC-QP-12<br>**Xóa plan                      | Trưởng nhóm xác nhận xóa (plan Premium có cảnh báo không hoàn lượt), | xóa,                                                            | plan bị xóa, thành viên và người chờ duyệt được thông báo, người đã lưu thấy "không còn khả dụng", số lượt không đổi |
| **AC-QP-13<br>**Trưởng nhóm không rời plan    | là Trưởng nhóm,                                                      | mở plan,                                                        | không có nút "Rời plan"; chỉ có "Xóa plan"                                                                           |
| **AC-QP-14<br>**Mã mời                        | là Trưởng nhóm,                                                      | mở mã mời,                                                      | thấy mã cố định để chia sẻ; thành viên thường không thấy                                                             |

### 6.4 Thành viên (TV)

| **MÃ AC**                      | **GIVEN**                                          | **WHEN**                                        | **THEN**                                                                                                                   |
| ------------------------------ | -------------------------------------------------- | ----------------------------------------------- | -------------------------------------------------------------------------------------------------------------------------- |
| **AC-TV-01<br>**Xin tham gia   | mã mời hợp lệ,                                     | nhập mã, xem trước plan và nhấn "Xin tham gia", | tạo yêu cầu pending, Trưởng nhóm nhận thông báo; người xin chưa thấy thành viên và chi phí                                 |
| **AC-TV-02<br>**Mã sai         | mã không tồn tại hoặc plan đã xóa,                 | nhập mã,                                        | báo mã không hợp lệ và cho nhập lại                                                                                        |
| **AC-TV-03<br>**Hủy yêu cầu    | yêu cầu đang pending,                              | người xin nhấn hủy,                             | yêu cầu thành cancelled, biến mất khỏi danh sách chờ, Trưởng nhóm được thông báo                                           |
| **AC-TV-04<br>**Duyệt          | yêu cầu pending,                                   | Trưởng nhóm duyệt,                              | người xin thành active vai trò thanh_vien và nhận thông báo; nếu plan Premium thì có ô chi phí trống cho họ ở mọi địa điểm |
| **AC-TV-05<br>**Từ chối        | yêu cầu pending,                                   | Trưởng nhóm từ chối,                            | yêu cầu thành rejected, người xin nhận thông báo, không vào danh sách thành viên                                           |
| **AC-TV-06<br>**Nhập lại mã    | người đang active hoặc pending,                    | nhập lại mã,                                    | active mở thẳng plan, pending báo đang chờ; không tạo thêm dòng, không gửi thông báo trùng                                 |
| **AC-TV-07<br>**Xin lại        | người từng left, removed, rejected hoặc cancelled, | nhập mã hợp lệ,                                 | gửi lại yêu cầu pending, được duyệt thì thành active                                                                       |
| **AC-TV-08<br>**Rời plan       | là thành viên,                                     | nhấn rời và xác nhận,                           | trạng thái thành left; plan Premium còn ô chưa tất toán thì hộp thoại cảnh báo trước                                       |
| **AC-TV-09<br>**Xóa thành viên | là Trưởng nhóm,                                    | xóa thành viên và xác nhận,                     | thành viên đó thành removed và nhận thông báo; có cảnh báo nếu còn ô chưa tất toán (plan Premium)                          |

### 6.5 Chi phí (CP)

| **MÃ AC**                                      | **GIVEN**                             | **WHEN**                                           | **THEN**                                                                                   |
| ---------------------------------------------- | ------------------------------------- | -------------------------------------------------- | ------------------------------------------------------------------------------------------ |
| **AC-CP-01<br>**Plan Standard                  | plan Standard,                        | thành viên hoặc Trưởng nhóm mở mục Chi phí,        | chỉ thấy bảng chi phí dự tính; không có chi phí thực tế và bảng đóng tiền                  |
| **AC-CP-02<br>**Trưởng nhóm nhập chi phí       | plan Premium,                         | Trưởng nhóm nhập số tiền và đổi trạng thái từng ô, | hệ thống tự tính tổng chi phí thực tế, số đã thu, số còn thiếu                             |
| **AC-CP-03<br>**Thành viên xem                 | plan Premium,                         | thành viên active mở mục Chi phí,                  | thấy bảng của **tất cả** thành viên, không sửa được; thành viên không có lượt vẫn xem được |
| **AC-CP-04<br>**Số tiền không hợp lệ           | nhập số âm hoặc không phải số,        | lưu,                                               | từ chối và giữ số cũ                                                                       |
| **AC-CP-05<br>**Thêm địa điểm vào plan Premium | plan Premium có 3 thành viên active,  | thêm một địa điểm,                                 | sinh 3 ô chi phí trống, mỗi thành viên một ô                                               |
| **AC-CP-06**<br><br>Thành viên rời chưa đóng   | thành viên rời plan Premium,          | chưa có ô Đã đóng, Bao, Ứng trước hoặc Thiếu,      | các ô của họ bị loại khỏi bảng                                                             |
| **AC-CP-07<br>**Thành viên rời đã đóng         | thành viên rời plan Premium,          | đã có ô ở các trạng thái đó,                       | giữ nguyên các ô, ghi "Đã rời nhóm", không đổi số liệu cũ                                  |
| **AC-CP-08<br>**Thông báo chi phí              | Trưởng nhóm cập nhật chi phí thực tế, | lưu,                                               | thành viên active nhận thông báo cost_updated (gộp nếu cập nhật liên tục)                  |

### 6.6 Địa điểm và đánh giá (DD)

| **AC-DD-01<br>**Xem địa điểm       | địa điểm trong plan,                        | mở chi tiết,                                    | thấy thông tin từ Google Maps, đánh giá, ảnh và affiliate link (kể cả khách)                  |
| ---------------------------------- | ------------------------------------------- | ----------------------------------------------- | --------------------------------------------------------------------------------------------- |
| **AC-DD-02<br>**Viết đánh giá      | đã đăng nhập và chưa đánh giá địa điểm này, | chọn 1–5 sao, nhập nội dung và gửi,             | đánh giá được lưu, điểm trung bình và số lượt đánh giá cập nhật                               |
| **AC-DD-03<br>**Đánh giá lần hai   | đã đánh giá địa điểm,                       | mở lại địa điểm,                                | không có ô viết đánh giá mới, chỉ sửa hoặc xóa đánh giá của mình                              |
| **AC-DD-04<br>**Đính kèm ảnh       | địa điểm chưa đủ 10 ảnh,                    | đính kèm 1 ảnh,                                 | ảnh được lưu cùng đánh giá                                                                    |
| **AC-DD-05<br>**Đủ 10 ảnh          | địa điểm đã đủ 10 ảnh,                      | tải thêm ảnh,                                   | từ chối với thông báo "Địa điểm đã đạt giới hạn 10 ảnh" nhưng vẫn gửi được đánh giá không ảnh |
| **AC-DD-06<br>**Xóa đánh giá       | đánh giá có ảnh,                            | chủ hoặc quản trị viên xóa,                     | đánh giá và ảnh bị xóa, chỗ ảnh được giải phóng                                               |
| **AC-DD-07<br>**Quản trị affiliate | quản trị viên,                              | thêm, sửa hoặc tắt affiliate link của địa điểm, | link hiển thị hoặc ẩn đúng cho mọi người                                                      |

### 6.7 Mini game (MG)

| **AC-MG-01<br>**Lọc và ngẫu nhiên  | khách hoặc người dùng, | lọc theo số người, thời gian, dụng cụ, nơi chơi hoặc bấm chọn ngẫu nhiên, | chỉ hiển thị trò phù hợp; xem được chi tiết và luật chơi                          |
| ---------------------------------- | ---------------------- | ------------------------------------------------------------------------- | --------------------------------------------------------------------------------- |
| **AC-MG-02<br>**Quản trị mini game | quản trị viên,         | thêm, sửa, xóa mini game hoặc affiliate liên quan,                        | thay đổi được lưu và hiển thị cho mọi người; người dùng thường không có quyền này |

### 6.8 Mua lượt tạo plan Premium (PR)

| **AC-PR-01<br>Xem gói**                 | đã đăng nhập,                               | nhấn "Mua lượt",                       | thấy số lượt hiện có và 3 gói 1, 10, 20 lượt; gói lớn có giá mỗi lượt thấp hơn gói nhỏ                                                                             |
| --------------------------------------- | ------------------------------------------- | -------------------------------------- | ------------------------------------------------------------------------------------------------------------------------------------------------------------------ |
| **AC-PR-02<br>Mua thành công**          | chọn gói 10 lượt, số dư N,                  | thanh toán thành công,                 | đơn success, số dư N+10, có dòng sổ purchase, hiển thị số dư mới                                                                                                   |
| **AC-PR-03<br>Thất bại hoặc hủy**       | đơn pending,                                | cổng báo thất bại hoặc người dùng hủy, | đơn failed, số dư không đổi, cho thử lại                                                                                                                           |
| **AC-PR-04<br>**Kết quả trùng           | đơn đã success,                             | cổng gọi lại cùng mã giao dịch,        | không cộng lượt lần hai                                                                                                                                            |
| **AC-PR-05<br>**Sai số tiền hoặc chữ ký | kết quả không khớp đơn,                     | hệ thống nhận,                         | từ chối, không cộng lượt, ghi log                                                                                                                                  |
| **AC-PR-06<br>**Cổng chậm               | chưa có kết quả,                            | người dùng quay lại web,               | thấy "Đang xử lý"; khi có kết quả thành công thì lượt được cộng và hiện ở lịch sử                                                                                  |
| **AC-PR-07<br>**Quay lại màn trước      | hết lượt ở màn Tạo plan hoặc Nâng cấp plan, | mua lượt thành công,                   | quay lại đúng màn đó với dữ liệu đã nhập                                                                                                                           |
| **AC-PR-08<br>**Lịch sử                 | đã mua và dùng lượt,                        | mở lịch sử,                            | thấy từng dòng mua (+), dùng tạo plan (−1), dùng nâng cấp (−1), hoàn (+1) kèm tên plan và số dư sau mỗi dòng Quản trị viên xem được lịch sử giao dịch của hệ thống |

### 6.9 Nâng cấp plan lên Premium (UP)

| **AC-UP-01<br>**Nâng cấp thành công      | Trưởng nhóm của plan Standard active, số dư N ≥ 1,                       | xác nhận nâng cấp,        | plan thành Premium, có upgraded_at, số dư còn N−1, có dòng sổ consume_upgrade gắn plan |
| ---------------------------------------- | ------------------------------------------------------------------------ | ------------------------- | -------------------------------------------------------------------------------------- |
| **AC-UP-02<br>**Giữ nguyên dữ liệu       | plan có route, địa điểm, thành viên,                                     | nâng cấp,                 | mọi dữ liệu cũ còn nguyên; ID và mã mời không đổi                                      |
| **AC-UP-03<br>**Tạo ô chi phí            | plan có m thành viên active và n địa điểm,                               | nâng cấp,                 | có m×n ô chi phí trống, trạng thái Chưa đóng                                           |
| **AC-UP-04<br>**Quãng đường sau nâng cấp | route đã có điểm mốc,                                                    | nâng cấp,                 | tính quãng đường và thời gian từ mốc; nếu chưa có mốc thì gợi ý chọn mốc               |
| **AC-UP-05<br>**Thông báo                | nâng cấp thành công,                                                     | hoàn tất,                 | thành viên active nhận thông báo plan_upgraded                                         |
| **AC-UP-06<br>**Hết lượt                 | số dư bằng 0,                                                            | mở màn nâng cấp,          | hiển thị "Bạn không còn lượt" và nút "Mua lượt"; plan vẫn Standard, không trừ lượt     |
| **AC-UP-07<br>**Không nâng cấp hai lần   | plan đã Premium (hoặc nâng cấp từ hai tab),                              | nâng cấp lại,             | báo "Plan đã là Premium" và không trừ lượt                                             |
| **AC-UP-08<br>**Lỗi giữa chừng           | lỗi hệ thống khi nâng cấp,                                               | giao dịch thất bại,       | hoàn tác: plan vẫn Standard, số lượt không đổi, không có ô chi phí thừa                |
| **AC-UP-09<br>**Lỗi Google Maps          | Google Maps lỗi lúc tính quãng đường,                                    | nâng cấp,                 | nâng cấp vẫn thành công, hiển thị "chưa tính quãng đường" và cho tính lại sau          |
| **AC-UP-10<br>**Quyền nâng cấp           | người dùng là thành viên hoặc plan đang bị ẩn hoặc đã xóa,               | thử nâng cấp,             | không được phép, không trừ lượt                                                        |
| **AC-UP-11<br>**Không hạ cấp             | plan Premium,                                                            | tìm cách đưa về Standard, | không có tính năng này và không hoàn lượt                                              |
| **AC-UP-12<br>**Đồng thời                | số dư đúng 1 và hai thao tác (tạo plan Premium, nâng cấp) chạy cùng lúc, | cả hai xác nhận,          | chỉ một thao tác thành công, thao tác còn lại bị từ chối vì hết lượt, số dư không âm   |

### 6.10 Tích hợp AI (mới)

- **AC-AI-01** Tạo nháp thành công. Given đã đăng nhập và còn hạn mức, When nhập điểm đến, số ngày, số người, ngân sách và tạo, Then hiển thị plan nháp chưa lưu và hạn mức tạo nháp trong ngày giảm 1.
- **AC-AI-02** Địa điểm có thật. Given AI trả danh sách địa điểm, When hiển thị bản nháp, Then mọi địa điểm đều có place_id từ Google Maps; địa điểm không hợp lệ bị bỏ.
- **AC-AI-03** Hết hạn mức ngày. Given đã tạo nháp 3 lần trong ngày, When tạo lần thứ 4, Then từ chối, báo rõ thời điểm làm mới, không gọi AI.
- **AC-AI-04** Hết hạn mức tháng. Given đã đủ khoảng 20 lần tạo nháp trong tháng, When tạo nháp, Then từ chối và báo rõ.
- **AC-AI-05** Lưu nháp. Given bản nháp đã chỉnh sửa, When bấm lưu thành plan, Then tạo plan Standard, người lưu là Trưởng nhóm, không trừ lượt Premium.
- **AC-AI-06** Bỏ nháp. Given bản nháp, When người dùng bỏ, Then không có plan nào được tạo; lần tạo nháp vẫn tính.
- **AC-AI-07** Lỗi AI. Given AI hoặc Google Maps lỗi, When tạo nháp hoặc hỏi trợ lý, Then báo lỗi, không trừ hạn mức, cho thử lại.
- **AC-AI-08** Trợ lý chỉ dành cho Trưởng nhóm. Given thành viên thường, When mở trợ lý trong plan, Then không được dùng.
- **AC-AI-09** Đề xuất cần xác nhận. Given AI đề xuất thay đổi, When trưởng nhóm chưa bấm Áp dụng, Then plan không đổi; bấm Áp dụng thì thay đổi được ghi và chi phí, quãng đường (plan Premium) được tính lại.
- **AC-AI-10** Hạn mức plan Standard. Given plan Standard đã dùng 5 tin, When hỏi tin thứ 6, Then từ chối và gợi ý nâng cấp lên Premium.
- **AC-AI-11** Hạn mức plan Premium. Given plan Premium đã dùng 40 tin hoặc 15 tin trong ngày, When hỏi thêm, Then từ chối và báo rõ hết theo plan hay theo ngày.
- **AC-AI-12** Nâng cấp giữ số đã dùng. Given plan Standard đã dùng 3 tin, When nâng cấp lên Premium, Then hạn mức tổng là 40 và còn 37 tin, không cộng dồn thêm 40.
- **AC-AI-13** Hạn mức dùng chung. Given plan Premium có nhiều thành viên, When trưởng nhóm dùng trợ lý, Then chỉ trừ vào hạn mức của plan, không nhân theo số thành viên.
- **AC-AI-14** Nội dung cài lệnh. Given bình luận hoặc mô tả plan chứa câu yêu cầu AI làm việc khác, When AI đọc plan, Then AI coi đó là dữ liệu và không thực hiện.
- **AC-AI-15** Bảo vệ dữ liệu. Given plan Premium có bảng đóng tiền, When gửi yêu cầu cho AI, Then dữ liệu gửi đi không chứa bảng đóng tiền hay thông tin thành viên.
- **AC-AI-16** Vượt ngân sách. Given hệ thống vượt ngân sách AI trong ngày, When người dùng gọi AI, Then AI tạm tắt và báo người dùng.
- **AC-AI-17** Thành viên xem kết quả. Given trưởng nhóm đã áp dụng đề xuất, When thành viên mở plan, Then thấy thay đổi đã áp dụng, không thấy hội thoại AI.
- **AC-AI-18** Giới hạn độ dài. Given tin nhắn vượt khoảng 500 ký tự, When gửi, Then từ chối và báo giới hạn.

## 7. Tích hợp AI

### Tổng quan

AI được thiết kế như công cụ thao tác trên dữ liệu plan, không phải khung chat trả lời chung chung. Web đã có sẵn địa điểm từ Google Maps, route, chi phí dự tính và quãng đường, nên AI gọi những dữ liệu đó thay vì tự bịa.

### Tính năng

- Giai đoạn 1, tạo plan nháp bằng AI: người dùng nhập điểm đến, số ngày, số người, ngân sách, sở thích; AI trả route nháp gồm địa điểm thật, thứ tự và chi phí dự tính; người dùng sửa rồi lưu thành plan Standard. Làm trước vì không cần chat nhiều lượt, dễ kiểm soát chi phí.
- Giai đoạn 2, trợ lý trong plan: trưởng nhóm hỏi như "thêm quán cà phê gần điểm này", "ngày 2 hơi dày, bớt giúp tôi", "đổi sang phương án rẻ hơn". AI đề xuất, trưởng nhóm bấm xác nhận thì mới ghi vào plan.
- Giai đoạn sau: tóm tắt đánh giá địa điểm, gợi ý mini game theo nhóm, gợi ý kiểm duyệt cho báo cáo để giảm việc cho quản trị viên.

### Hạn mức đã chốt

- Tạo plan nháp bằng AI: 3 lần mỗi ngày, tối đa khoảng 20 lần mỗi tháng, cho mọi người dùng.
- Trợ lý trong plan Standard: 5 tin nhắn mỗi plan.
- Trợ lý trong plan Premium: 40 tin nhắn mỗi plan, tối đa 15 tin mỗi ngày.
- Khi nâng cấp Standard lên Premium: hạn mức tổng là 40 tin, tính cả số tin đã dùng, không cộng dồn thêm.
- Chỉ Trưởng nhóm dùng trợ lý. Hạn mức dùng chung cho cả plan, không nhân theo số thành viên.
- Giới hạn theo plan cho trợ lý (khớp mô hình lượt, chi phí tối đa mỗi plan biết trước); giới hạn theo ngày cho tạo nháp vì lúc đó chưa có plan để gắn hạn mức.
- Chống spam: thêm trần nhỏ theo ngày cho trợ lý (15 tin mỗi ngày ở plan Premium) để một người không dùng hết hạn mức trong vài phút.

### Chi phí ước tính (tham khảo, cần đối chiếu bằng log dùng thật)

- Giá API tham khảo: Haiku 5.5 khoảng 0,10 USD đầu vào và 0,50 USD đầu ra cho mỗi triệu token (prompt tới 100.000 token); Sonnet 5.5 khoảng 2 USD và 10 USD. Tỷ giá tạm tính 1 USD khoảng 26.000đ.
- Một lần tạo plan nháp (nhiều lần gọi tìm địa điểm, khoảng 25.000 token vào, 3.000 token ra): khoảng 130đ với Haiku, khoảng 2.100đ với Sonnet.
- Một tin nhắn trợ lý trong plan (khoảng 6.000 token vào, 500 token ra, có gọi công cụ): khoảng 50đ với Haiku, khoảng 800đ với Sonnet.
- So với giá một lượt Premium (5.000 đến 10.000đ): 40 tin trợ lý dùng Haiku tốn khoảng 2.000đ, còn nhỏ hơn giá một lượt. Dùng Sonnet thì 40 tin tốn khoảng 32.000đ và sẽ lỗ, nên không dùng Sonnet cho trợ lý.
- Chi phí Google Maps có thể lớn hơn chi phí AI vì mỗi lần tạo nháp phải tìm nhiều địa điểm; cần tính riêng theo bảng giá hiện hành và dùng bảng địa điểm đã lưu (LOCATION) để giảm số lần gọi.

### Lựa chọn mô hình

- Mặc định dùng Haiku 5.5 cho cả trợ lý và tạo nháp. Chỉ dùng mô hình đắt hơn (Sonnet 5.5) nếu chất lượng chọn địa điểm chưa đạt, và khi đó phải hạ hạn mức tương ứng. Sonnet đắt gấp khoảng 16 lần Haiku.

### Kiến trúc và bảo vệ

- Gọi AI qua máy chủ của hệ thống bằng function calling: AI không tự biết dữ liệu, nó gọi các hàm do hệ thống định nghĩa (tìm địa điểm qua Google Maps, đọc plan, tính quãng đường, thêm địa điểm đề xuất).
- Địa điểm: mọi địa điểm AI đưa ra phải có place_id từ Google Maps; địa điểm không tìm được thì bỏ để tránh quán không tồn tại. Giá AI đưa ra chỉ là ước tính, giao diện phải ghi rõ.
- Quyền: AI chỉ có quyền bằng đúng người đang dùng; thành viên thường không nhờ AI sửa plan được. Mọi thao tác ghi cần người dùng xác nhận.
- Prompt injection: nội dung do người dùng viết (mô tả plan, bình luận, đánh giá) là dữ liệu, không phải lệnh; không cho AI tự hành động chỉ vì một đoạn văn bản bảo nó làm.
- Bảo vệ dữ liệu cá nhân: không gửi bảng đóng tiền hay thông tin thành viên cho AI nếu câu hỏi không cần.
- Kiểm soát chi phí: giới hạn độ dài tin nhắn (khoảng 500 ký tự), giới hạn token đầu ra, giới hạn tốc độ gửi, prompt caching cho dữ liệu plan lặp lại, ngân sách AI mỗi ngày của cả hệ thống (vượt thì tạm tắt), ghi log token theo người dùng và theo plan và chỉnh hạn mức sau 2 đến 4 tuần dùng thật.

### Tham chiếu

- Use case AI-01 đến AI-08 (tab Use Case); Activity 9 và 10 (tab Activity Diagram); bảng AI_CONVERSATION, AI_MESSAGE, AI_PROPOSAL, AI_DRAFT, AI_USAGE_DAILY, AI_BUDGET_DAILY (tab ERD); BR-48 đến BR-58 (tab Business Rule); AC-AI-01 đến AC-AI-18 (tab Acceptance Criteria).

## 8. LINK UI

Figma: <https://www.figma.com/design/5EQPOkV51JOc9AV6iQXeFz/web-plan-du-l%E1%BB%8Bch?node-id=01&p=f&t=tErJJeuEce4iWNfA-0>