# Đối chiếu PickleHub với tài liệu Word

## Mô hình tài khoản
- `admin`: Quản trị viên đồng thời là chủ sân duy nhất.
- `staff`: Nhân viên do Admin tạo.
- `customer`: Khách hàng tự đăng ký.
- Không có vai trò `owner` riêng hoặc cổng đối tác nhiều chủ sân.

## Chức năng có trong mã nguồn gốc
- Đăng ký, đăng nhập, quên mật khẩu; hồ sơ khách hàng.
- Tìm sân, lịch trực quan, đặt sân theo bước 30 phút, kiểm tra xung đột máy chủ.
- Quản lý đặt sân, thanh toán bằng ảnh chuyển khoản và duyệt thủ công.
- Dịch vụ, đơn dịch vụ, kho, nhập/xuất/giữ/trả hàng.
- Điểm thành viên, báo cáo doanh thu, phân quyền.

## Bổ sung trong bản này
- Tính giá máy chủ theo các khung giờ Bảng 3.4, chia mỗi 30 phút; form đặt sân quản trị dùng cùng bộ tính.
- Giữ lịch 15 phút trong ngày và tối đa 24 giờ cho ngày tương lai, không vượt giờ bắt đầu.
- Ngưỡng thanh toán: đặt trước ít nhất 48 giờ cần tối thiểu 50% tiền sân và toàn bộ dịch vụ; đặt dưới 48 giờ cần thanh toán đủ.
- Tạo lịch cố định theo tháng, kiểm tra xung đột toàn nhóm và tổng hợp các buổi thành nhóm hóa đơn.
- Yêu cầu hủy/hoàn tiền, tính mức hoàn theo mốc 24 giờ/6 giờ; Admin duyệt và ghi nhận khoản hoàn thực tế.
- Trang bản đồ, cấu hình địa chỉ và URL Google Maps embed.
- Trợ lý FAQ nổi với câu hỏi nhanh.

## Giới hạn còn lại cần biết
- Lịch tháng đã tạo các booking con và trang tổng hợp nhóm, nhưng ảnh chuyển khoản chung và phân bổ tự động khoản thanh toán tháng vào từng buổi chưa được triển khai; từng booking vẫn đối soát riêng.
- Trợ lý hiện là FAQ có sẵn, chưa kết nối OpenAI API.
- Google Maps cần Admin tự nhập địa chỉ và URL nhúng hợp lệ.
- Chưa thể kiểm thử tích hợp trên MySQL của máy người dùng trong môi trường này. Cần chạy migration trên bản sao database trước và kiểm tra các luồng thực tế.
- Không triển khai gán nhân viên theo nhiều khu sân vì mô hình người dùng đã chốt là một chủ sân duy nhất.
