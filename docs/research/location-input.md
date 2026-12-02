# Chọn vị trí cho địa điểm ít phổ biến

Ngày tra cứu: 02/12/2026

## Kết luận

Nên hỗ trợ song song hai cách chọn vị trí trong cùng một form:

1. Tìm tên/địa chỉ trên OpenStreetMap (OSM), chỉ gửi yêu cầu khi người dùng bấm tìm.
2. Dán tọa độ WGS84 hoặc nhập địa chỉ/tên riêng; cho phép xác nhận điểm trên bản đồ và lưu tọa độ do người gửi cung cấp.

Với địa điểm nhỏ chưa có trong OSM, tọa độ là cách xác định vị trí đáng tin cậy hơn chỉ nhập địa chỉ. Có thể dùng Nominatim reverse để gợi ý địa chỉ gần đó, nhưng phải giữ nguyên tọa độ người dùng chọn và cho phép sửa địa chỉ: reverse geocoding trả về đối tượng OSM phù hợp gần nhất, không đảm bảo là địa chỉ chính xác của điểm đó. Nếu không có dữ liệu OSM, vẫn cần cho phép gửi đề xuất cùng tọa độ và thông tin do người dùng tự nhập.

## Luồng đề xuất

- Gộp tìm/chọn vị trí và nhập tên, mô tả, ảnh trên một trang.
- Cho người gửi chọn “Tìm trên OSM” hoặc “Nhập tọa độ/địa chỉ”.
- Với tọa độ, chấp nhận độ thập phân `vĩ độ, kinh độ`, xác thực latitude từ `-90` đến `90`, longitude từ `-180` đến `180`; hiển thị lại pin để người gửi kiểm tra.
- Ghi rõ nguồn vị trí là OSM hay do người gửi cung cấp; không gắn nhãn OSM cho tọa độ thủ công.
- Giữ toàn bộ nội dung và ảnh do người gửi nhập ở trạng thái riêng tư cho tới khi admin duyệt. Chỉ sau duyệt mới tạo/cập nhật dữ liệu danh bạ công khai.
- Không cần tích hợp Google Maps API: người dùng có thể tự sao chép tọa độ từ Google Maps và dán vào form. Dữ liệu địa chỉ/địa điểm hiển thị công khai nên do người gửi nhập hoặc do nguồn OSM trả về, có ghi nguồn tương ứng.

## Ràng buộc nguồn dữ liệu

- Nominatim Search hỗ trợ tìm địa điểm bằng truy vấn địa chỉ dạng tự do hoặc có cấu trúc; kết quả phụ thuộc dữ liệu được lập chỉ mục trong OSM. Tìm kiếm không đảm bảo tìm được địa điểm vắng/không có dữ liệu.
- Nominatim Reverse nhận latitude/longitude WGS84 nhưng trả về đối tượng OSM phù hợp gần nhất, có thể cho địa chỉ không khớp điểm chính xác; khu vực không có dữ liệu có thể không trả kết quả.
- Máy chủ công cộng Nominatim giới hạn tối đa một yêu cầu/giây cho toàn ứng dụng, yêu cầu User-Agent hoặc Referer nhận diện ứng dụng, attribution rõ ràng và không cho phép autocomplete. Yêu cầu do người dùng chủ động gửi được chấp nhận ở quy mô vừa phải; cần cache và có khả năng đổi nhà cung cấp.
- Dữ liệu OSM thuộc ODbL và cần attribution phù hợp. Không nên trộn dữ liệu địa chỉ/POI lấy từ Google vào bản ghi có nguồn OSM.

## Nguồn chính thức

- OpenStreetMap Foundation, [Nominatim Usage Policy](https://operations.osmfoundation.org/policies/nominatim/): giới hạn request, User-Agent/Referer, attribution, ODbL, autocomplete, cache và yêu cầu hỗ trợ đổi dịch vụ.
- Nominatim, [Search API](https://nominatim.org/release-docs/latest/api/Search/): truy vấn tự do/có cấu trúc và giới hạn kết quả theo dữ liệu tìm kiếm.
- Nominatim, [Reverse Geocoding API](https://nominatim.org/release-docs/latest/api/Reverse/): đầu vào tọa độ WGS84, hành vi lấy đối tượng gần nhất và trường hợp không có dữ liệu.
- Google Maps Help, [Search by latitude & longitude in Google Maps](https://support.google.com/maps/answer/18539?hl=en): cách sao chép tọa độ và định dạng tọa độ thập phân; latitude đứng trước longitude; miền giá trị hợp lệ.
