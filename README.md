# DukeCuoi_PickleHub

Muốn trình bày đồ án với thầy, xem [TRINH_BAY_DO_AN.md](TRINH_BAY_DO_AN.md) để biết 5 class nghiệp vụ chính và thứ tự file cần mở.

Ứng dụng PHP thuần, giao diện tiếng Việt cho khách đặt sân pickleball và bộ phận quản lý vận hành sân.

## Cài đặt PickleHub độc lập trên XAMPP

1. Giải nén thư mục `quan-ly-san-pick1` vào `C:\xampp\htdocs\`.
2. Mở XAMPP và bật Apache, MySQL.
3. Mở phpMyAdmin, tạo database `picklehub_rieng` (hoặc chạy toàn bộ file `database.sql`, file này có lệnh tạo database và chọn database).
4. Kiểm tra thông tin kết nối trong `config/database.php` (mặc định: host `127.0.0.1`, user `root`, mật khẩu rỗng, database `picklehub_rieng`).
5. Mở `http://localhost/quan-ly-san-pick1/setup.php` để tạo tài khoản Admin đầu tiên. Nhập họ tên, email, username và mật khẩu 6–20 ký tự.
6. Đăng nhập bằng tài khoản vừa tạo. Đây là tài khoản Admin đồng thời là Chủ sân duy nhất của PickleHub.
7. Vào **Hệ thống → Phân quyền tài khoản** để tạo tài khoản Nhân viên. Khách hàng tự tạo tài khoản tại **Đăng ký**.

Không dùng mật khẩu mẫu được ghi trong các bản README cũ. Tài khoản Admin phải do bạn tự tạo qua `setup.php`. Nếu database đã có dữ liệu, hãy sao lưu trước khi chạy bất kỳ lệnh nhập/nâng cấp SQL nào.

## Mô hình tài khoản và quyền

PickleHub sử dụng một chủ sở hữu duy nhất; **Admin chính là Chủ sân**, không có vai trò Owner riêng và không có quy trình đăng ký/duyệt nhiều chủ sân.

| Vai trò | Quyền chính |
| --- | --- |
| Admin / Chủ sân | Toàn quyền quản lý sân, giá, khách hàng, đặt sân, thanh toán, dịch vụ, kho, báo cáo và tài khoản. |
| Nhân viên (Staff) | Xem danh sách sân và thực hiện các nghiệp vụ vận hành được cấp như dịch vụ, đơn dịch vụ và kho; không được tự sửa/thêm/ngừng sân hoặc giá sân. |
| Khách hàng (Customer) | Tự đăng ký, tìm sân, đặt sân, thanh toán, xem lịch sử và thông tin tài khoản của chính mình. |

Đăng ký công khai chỉ tạo vai trò `customer`, đồng thời tạo hồ sơ trong bảng `customers`. Admin tạo tài khoản `staff` trong **Hệ thống → Phân quyền tài khoản**. Tài khoản Admin đầu tiên được tạo qua `setup.php`. Email được lưu ở bảng `users` để sử dụng chức năng quên mật khẩu; email và username phải duy nhất.

## Công nghệ

- PHP 8.2+, MySQL 8+ hoặc MariaDB 10.4+ đi kèm XAMPP.
- PDO, prepared statements, InnoDB và utf8mb4.
- Bootstrap 5.3.3 lưu tại `assets/vendor/bootstrap/`, CSS riêng, responsive. Giao diện và menu hoạt động ngay cả khi không có Internet.
- Không cần Composer, Laravel hoặc framework backend.
- PHP cần bật pdo_mysql, mbstring và fileinfo. Nếu có GD, ảnh chuyển khoản được chuẩn hóa thành JPG; không có GD vẫn có thể dùng ảnh JPG/PNG/WebP đã kiểm tra, lưu trong thư mục riêng có chặn truy cập trực tiếp.

## Tài khoản và quyền truy cập

| Vai trò | Chức năng |
| --- | --- |
| Khách chưa đăng nhập | Xem sân, giá theo giờ và khung giờ đã có lịch; đăng ký hoặc đăng nhập. |
| Khách hàng | Đặt sân, quét QR và tải ảnh chuyển khoản, theo dõi trạng thái duyệt, xem/gọi/hủy dịch vụ đang chờ, xem số lượng hàng còn có thể gọi, điểm và hạng thành viên; cập nhật hồ sơ và mật khẩu. |
| Nhân viên | Xem và quản lý sân; xem lịch sân; quản lý danh mục và phục vụ dịch vụ; nhập hàng, xem tồn thực tế/đang giữ/còn có thể bán của từng mặt hàng. Không được tạo, sửa, hủy, duyệt đặt sân hoặc thanh toán sân. |
| Quản trị viên | Toàn bộ nghiệp vụ; quản lý khách hàng, đặt sân, duyệt chuyển khoản và thu tiền, xem/xuất báo cáo, tạo/khóa tài khoản, phân quyền và cộng/trừ điểm khách với lý do. |

Đăng ký công khai luôn tạo tài khoản khách cùng một hồ sơ khách hàng mới. Không tự nhận hồ sơ cũ qua số điện thoại. Khách chỉ xem và thao tác trên lượt đặt thuộc tài khoản của mình.

Biểu mẫu **Đăng ký khách** yêu cầu họ tên, email, số điện thoại, username, mật khẩu và xác nhận mật khẩu. Số điện thoại gồm đúng 10 chữ số và bắt đầu bằng 09, 08, 03, 07 hoặc 05. Admin có thể vào **Phân quyền tài khoản** để tạo, sửa, khóa tài khoản nhân viên và quản lý khách hàng. Quyền được đọc lại từ database ở mỗi yêu cầu.

Quyền và trạng thái tài khoản được đọc lại từ database ở mỗi yêu cầu. Không thể tự khóa/hạ quyền quản trị đang dùng hoặc loại bỏ quản trị viên hoạt động cuối cùng.

Giao diện dùng tông xanh sân pickleball, điểm nhấn xanh chanh, biểu tượng vợt và bóng pickleball, thẻ thông tin và bảng lịch ngang. Trang đăng nhập có hình sân bên cạnh biểu mẫu trên máy tính; trên điện thoại biểu mẫu chuyển thành một cột. Có nút hiện/ẩn mật khẩu và bố cục đăng nhập vẫn đầy đủ khi Bootstrap không tải được. Sau khi đăng nhập, menu chức năng nằm ở **thanh dọc bên trái**. Quản trị viên vào nhóm **ĐIỂM THƯỞNG → Quản lý điểm thưởng** để xem và điều chỉnh điểm khách. Trên điện thoại, bấm nút **☰** để mở cùng menu này. CSS và mã bảng lịch có phiên bản theo thời điểm cập nhật file để trình duyệt tải giao diện mới sau khi nâng cấp.

Trang tổng quan quản trị có ba thẻ việc cần xử lý: duyệt chuyển khoản, yêu cầu dịch vụ và kiểm tra kho, với số lượng cập nhật từ database. Các chỉ số đặt sân/doanh thu nằm bên dưới; biểu tượng vợt và bóng được dùng chung trên trang công khai, đăng nhập và khu quản lý.

## Luồng đặt sân và dịch vụ

1. Vào **Xem sân**, chọn ngày và sân trên bảng lịch ngang. Mỗi hàng là một sân, mỗi ô là 30 phút.
2. Chạm một ô trống để chọn **30 phút**; chạm chính ô đó lần nữa để **bỏ chọn**. Có thể đặt ngay **1 ô** hoặc chọn nhiều ô liền nhau trên cùng sân. Nếu các ô đang chọn bị ngắt quãng, chọn thêm ô ở giữa hoặc bỏ bớt ô trước khi tiếp tục.
3. Kiểm tra sân, thời gian và tiền dự kiến bên dưới bảng, rồi bấm **Tiếp tục đặt sân**.
4. Nếu chưa đăng nhập, đăng nhập hoặc đăng ký khách. Sân và giờ đã chọn được giữ trong phiên tối đa 30 phút và kiểm tra lại sau đăng nhập.
5. Ở biểu mẫu xác nhận, kiểm tra giá gốc, ưu đãi thành viên và số tiền sau giảm, rồi bấm **Tiếp tục thanh toán**. Yêu cầu ở trạng thái **Chờ thanh toán**, giữ khung giờ trong **10 phút** và mở trang thanh toán.
6. Quét QR nhận tiền của **NGUYỄN VĂN ĐỨC**, nhập đúng số tiền còn phải trả và nội dung **SAN + mã lượt đặt** trong ứng dụng ngân hàng hoặc ví. Tải ảnh giao dịch thành công lên trang trước khi hết 10 phút. Gửi ảnh thành công chuyển lượt đặt sang **Chờ xác nhận** và dừng hạn giữ chỗ trong lúc quản lý kiểm tra. Có thể thanh toán từng phần.
7. Quản trị viên vào **Duyệt chuyển khoản**, xem ảnh và đối chiếu tiền thực nhận trong tài khoản nhận tiền. Duyệt ảnh mới tạo một khoản thanh toán; khi tiền sân đã được thu đủ, lượt đặt tự chuyển sang **Đã xác nhận**. Nếu ảnh không đúng, ghi lý do từ chối để khách gửi lại.
8. Khách vào **Dịch vụ** trên menu để xem giá, tồn khả dụng rồi chọn lượt đặt để gọi dịch vụ; cũng có thể gọi tại **Lịch đặt của tôi → Chi tiết**. Nhân viên xử lý tại **Yêu cầu dịch vụ**; quản trị viên ghi nhận tiền thu tại quầy ở **Đặt sân → Chi tiết**.

Bảng lịch dùng xanh nhạt cho giờ trống, đỏ cho giờ đã có lịch, xám cho giờ đã qua và xanh đậm cho dải giờ đang chọn. Trên điện thoại, vuốt ngang trong bảng; tên sân vẫn cố định bên trái. Các nút Đầu ngày/Trưa/Chiều/Tối chuyển nhanh đến nhóm giờ. Mỗi lượt chọn một sân và một khoảng giờ liền nhau.

Bảng giá sân nằm ngay dưới lịch, dùng một ảnh chung của khu sân và các thẻ giá riêng cho từng sân. Mỗi thẻ hiển thị giá 1 giờ và 30 phút, đã tính ưu đãi nếu khách có hạng thành viên. Các ô lịch được chọn có dấu tích; chạm lại để bỏ chọn. Phần dưới trang có quyền lợi Bạc/Vàng/Kim cương và liên kết tư vấn Zalo/hotline 0368667983. Ô bận lấy từ dữ liệu đặt sân hiện có, loại trừ lượt đã hủy; lịch công khai không chứa tên hay số điện thoại khách. Giá và lịch trống được kiểm tra lại ở máy chủ khi gửi yêu cầu. Nếu dải giờ đã hết hạn hoặc vừa có người đặt, trang báo rõ để khách chọn lại.

QR dùng chính ảnh người nhận đã cung cấp. Đây là QR tĩnh: ứng dụng ngân hàng có thể không điền sẵn tiền và nội dung, nên khách cần nhập theo trang thanh toán rồi kiểm tra tên người nhận trước khi xác nhận chuyển. Website không kết nối API ngân hàng; ảnh gửi lên chỉ là yêu cầu đối soát. Quản lý phải kiểm tra tiền thực nhận trước khi duyệt. Ảnh đang chờ duyệt không tính doanh thu hoặc xác nhận sân. Tổng phải trả gồm tiền sân và dịch vụ chưa hủy; có thể thanh toán nhiều lần nhưng không thu vượt tổng tiền.

Giờ hoạt động mặc định **06:00–24:00**, tối thiểu **30 phút**, bắt đầu/kết thúc theo mốc 30 phút trong ngày chơi. Giá tiền sân tính theo thời lượng: **100.000đ/giờ → 50.000đ/30 phút**, **150.000đ/giờ → 75.000đ/30 phút**, sau đó trừ ưu đãi thành viên. Có thể đặt riêng ô **23:30–24:00** nếu giờ bắt đầu còn trong tương lai. Lượt chơi đến 24:00 kết thúc đúng **00:00 ngày kế tiếp**; không nhận các giờ qua đêm khác. Biểu mẫu ngày giờ và cơ sở dữ liệu dùng ngày kế tiếp với giờ 00:00, còn lịch sân hiển thị 24:00. Sửa OPENING_TIME và CLOSING_TIME tại config/app.php nếu cần. Giá sân và giá dịch vụ được chụp tại lúc tạo để giữ đúng lịch sử.

Hệ thống kiểm tra trùng lịch ở máy chủ, khóa hàng sân trong transaction khi đặt. Lượt đã hủy không giữ chỗ. Khách chỉ được hủy trước giờ bắt đầu; lượt đã thu tiền hoặc có dịch vụ đã phục vụ phải liên hệ quản trị viên xử lý. Chưa có nghiệp vụ hoàn tiền. Hủy sân đồng thời hủy các dịch vụ đang chờ. Không hoàn thành lượt đặt khi còn dịch vụ đang chờ.

Kho hàng dành cho mặt hàng vật lý. Trong **Dịch vụ**, bật **Theo dõi tồn kho** cho nước, cầu hoặc vật tư; mặt hàng cũ mặc định chưa theo dõi và cần kiểm kê rồi nhập số lượng thực tế. Vào **Kho** để ghi phiếu nhập (số lượng, giá nhập, nhà cung cấp, ghi chú) và xem lịch sử. **Còn có thể gọi = Trong kho − Đang giữ**. Khi khách gọi dịch vụ, số lượng được giữ; khi phục vụ thì xuất khỏi kho; khi hủy thì trả số đang giữ. Mặt hàng không còn tồn khả dụng hiển thị **HẾT HÀNG**, khóa số lượng, ghi chú và nút gọi; danh sách dịch vụ trong chi tiết lượt đặt cũng không cho chọn mặt hàng này. Máy chủ khóa bản ghi kho và kiểm tra lại tồn khả dụng trong transaction khi gửi đơn, nên không nhận đơn quá tồn ngay cả khi trang cũ vẫn còn mở hoặc có nhiều khách gọi cùng lúc. Dịch vụ không có hàng vật lý có thể để chế độ không theo dõi kho.

**Danh mục mẫu Kho hàng PickleHub:** sau khi import `database.sql` và `migration-warehouse-full.sql`, mở phpMyAdmin, chọn đúng database PickleHub rồi import file `seed-warehouse-catalog.sql`. File tự tạo danh mục Nước uống, Đồ ăn, Dụng cụ Pickleball, Vật tư; thêm sẵn nước suối, nước điện giải, snack, vợt cho thuê, bóng, quấn cán và khăn thể thao. File cũng bổ sung dịch vụ nhân công nhặt bóng vào danh mục dịch vụ khách gọi; các dịch vụ nước suối, thuê vợt và bóng đã có trong danh mục dịch vụ hiện tại được giữ nguyên. Chỉ SKU/mã dịch vụ chưa tồn tại mới được thêm; có thể import lại mà không tạo trùng hoặc ghi đè giá và tồn kho đã có. Hàng mới bắt đầu với tồn kho 0 và giá 0 để quản trị viên kiểm kê, nhập số lượng thực tế và đặt giá trước khi bán/cho thuê. **Người nhặt bóng là dịch vụ nhân công, không phải vật tư tồn kho**, nên được khai báo trong danh mục Dịch vụ với `track_stock = 0`. Kho hàng tổng hợp (`warehouse.php`) quản lý hàng bán/cho thuê; Kho dịch vụ (`inventory.php`) quản lý vật tư khách gọi theo lượt đặt, hai luồng tồn kho tách biệt để tránh tự ý trừ trùng.

Báo cáo doanh thu dùng **thời điểm thu tiền**, có ba chế độ **Theo ngày**, **Theo tháng**, **Khoảng ngày**; lọc thêm sân, phương thức và xuất CSV đúng bộ lọc hiện tại. Tiền dịch vụ được tính vào tổng thanh toán của lượt đặt.

## Điểm thưởng và hạng thành viên

- Khách bắt đầu từ **Khách thường** (0–499 điểm), sau đó lên **Bạc** (từ 500), **Vàng** (từ 2.000) và **Kim cương** (từ 5.000). Hạng được tính theo **số điểm hiện có**, nên có thể đổi khi quản trị viên điều chỉnh điểm.
- Ưu đãi cho lượt đặt sân mới: **Khách thường 0%**, **Bạc 5%**, **Vàng 10%**, **Kim cương 18%**. Chỉ giảm tiền thuê sân; dịch vụ giữ nguyên giá. Hạng và tỷ lệ giảm được lưu cùng giá gốc, tiền giảm, tiền sân phải trả tại lúc đặt, nên việc thay đổi điểm hoặc giá sân về sau không đổi hóa đơn đã tạo.
- Khi quản trị viên sửa sân hoặc thời gian của cùng khách, lượt đặt giữ tỷ lệ ưu đãi đã lưu; cùng sân giữ đơn giá đã lưu. Chỉ đổi ghi chú/trạng thái thì giữ nguyên toàn bộ tiền. Đổi khách dùng hạng hiện tại của khách mới và chỉ cho phép khi lượt đặt chưa có thanh toán, ảnh thanh toán hoặc dịch vụ còn hiệu lực. Giá trước ưu đãi và số tiền giảm được làm tròn đến đồng.
- **100.000đ tiền thuê sân thực tế đã thanh toán sau ưu đãi = 100 điểm** (1 điểm cho mỗi 1.000đ). Tiền dịch vụ không cộng điểm. Các khoản trả từng phần của một lượt đặt được cộng dồn; phần dưới 1.000đ được giữ trong lượt đặt đến lần thu tiếp theo. Ảnh chuyển khoản chỉ có điểm sau khi quản trị viên đối chiếu và duyệt, hoặc khi quản trị viên ghi nhận tiền thu trực tiếp.
- Khách vào **Điểm thành viên** để xem điểm hiện có, tiến độ đến hạng kế tiếp, điều kiện từng hạng và lịch sử. Quản trị viên xem và cộng/trừ điểm tại **Quản lý điểm thưởng**, phải nhập lý do. Không thể trừ quá số điểm hiện có.

## Cài mới trên máy khác

1. Cài XAMPP, khởi động Apache và MySQL.
2. Sao chép thư mục codeweb_qlisan vào C:\xampp\htdocs hoặc cấu hình Alias ổ D bên dưới.
3. Mở http://localhost/phpmyadmin, import **database.sql**. File tạo database picklehub_rieng, gồm cả bảng điểm thưởng, và không có mật khẩu quản trị dạng văn bản trong database. Với cài mới không cần chạy migration.
4. Kiểm tra config/database.php. Mặc định: host 127.0.0.1, port 3306, database picklehub_rieng, user root, mật khẩu trống.
5. Mở http://localhost/codeweb_qlisan/setup.php để tạo quản trị viên đầu tiên với mật khẩu từ 8 ký tự. Trang chỉ hoạt động trên localhost và khóa khi đã có quản trị viên.
6. Đăng nhập, thêm sân/dịch vụ rồi cho khách đăng ký.

Có thể dùng biến môi trường `PICKLEHUB_DB_HOST`, `PICKLEHUB_DB_PORT`, `PICKLEHUB_DB_NAME`, `PICKLEHUB_DB_USER`, `PICKLEHUB_DB_PASSWORD`. Các biến `BADMINTON_DB_*` cũ còn được nhận cho host, port, user và password để tương thích; tên database mặc định đã chuyển sang `picklehub_rieng`.

Database chính là `picklehub_rieng`, cùng tên website **DukeCuoi_PickleHub**. Phiên đăng nhập dùng tên `picklehub_rieng`.

### Dùng project ở ổ D

Trên máy này Apache đã trỏ tới project ổ D. Trên máy khác, thêm vào C:\xampp\apache\conf\extra\httpd-vhosts.conf rồi khởi động lại Apache:

    Alias "/codeweb_qlisan/" "D:/DaiHoc_MonHoc/Mon_Thu_6_WebOOP/BTL_nhom9/codeweb_qlisan/"
    <Directory "D:/DaiHoc_MonHoc/Mon_Thu_6_WebOOP/BTL_nhom9/codeweb_qlisan">
        Options FollowSymLinks
        AllowOverride All
        Require all granted
    </Directory>

Đảm bảo httpd.conf có Include conf/extra/httpd-vhosts.conf. Giữ AllowOverride All để các file .htaccess bảo vệ config, includes, scripts và database.sql.

## Nâng cấp bản quản lý cũ

Sao lưu mã nguồn và database trước khi chạy. **Không xóa/import lại database cũ.** Trong XAMPP, **dừng Apache và giữ MySQL chạy** trước khi thay mã nguồn hoặc đổi schema. Sao chép đầy đủ bản mã nguồn mới, **giữ nguyên cấu hình trong `config/` và ảnh khách đã tải lên trong `storage/`; không xóa các file hiện có hoặc import `database.sql`**. Mở PowerShell và chạy các migration còn thiếu theo thứ tự dưới đây, rồi **khởi động lại Apache sau khi tất cả lệnh thành công**. Cách này tránh để mã nguồn cũ tiếp tục tạo lượt đặt khi database đã thêm các cột giá và ưu đãi bắt buộc. Nếu bản đang dùng đã có tài khoản khách, dịch vụ, kho và duyệt ảnh chuyển khoản thì chạy `migrate_loyalty.php` rồi `migrate_membership_discounts.php`. Nếu đã có điểm thành viên thì chỉ cần migration ưu đãi còn thiếu.

Bản quản lý cũ chưa có tài khoản khách cần chạy:

    & 'C:\xampp\php\php.exe' 'D:\DaiHoc_MonHoc\Mon_Thu_6_WebOOP\BTL_nhom9\codeweb_qlisan\scripts\migrate_customer_portal.php'

Migration cũ thêm vai trò khách, liên kết hồ sơ và các bảng dịch vụ; giữ lại users/courts/customers/bookings/payments. Sau đó chạy lệnh nâng cấp kho và ảnh thanh toán:

    & 'C:\xampp\php\php.exe' 'D:\DaiHoc_MonHoc\Mon_Thu_6_WebOOP\BTL_nhom9\codeweb_qlisan\scripts\migrate_stock_payments.php'

Lệnh thứ hai thêm cột tồn kho, nguồn đặt sân và bảng phiếu kho/ảnh thanh toán; không thay đổi số lượng hàng hoặc khoản tiền cũ. Sau đó tạo bảng điểm và đối chiếu thanh toán đã thu:

    & 'C:\xampp\php\php.exe' 'D:\DaiHoc_MonHoc\Mon_Thu_6_WebOOP\BTL_nhom9\codeweb_qlisan\scripts\migrate_loyalty.php'

Migration điểm cộng điểm cho các thanh toán cũ theo tiền thuê sân, kể cả khách chưa có tài khoản đăng nhập; chạy lại không cộng trùng. Tiếp theo thêm các cột lưu ưu đãi thành viên:

    & 'C:\xampp\php\php.exe' 'D:\DaiHoc_MonHoc\Mon_Thu_6_WebOOP\BTL_nhom9\codeweb_qlisan\scripts\migrate_membership_discounts.php'

Migration ưu đãi giữ nguyên số tiền của tất cả lượt đặt cũ, khởi tạo mức giảm 0% cho các lượt này. Các lượt đặt mới nhận mức giảm theo hạng tại lúc tạo. Chạy lại migration không thay đổi số tiền hoặc ưu đãi đã lưu. Các migration chạy từ dòng lệnh, không mở trực tiếp qua trình duyệt. Trước khi nâng cấp database thật, sao lưu database bằng phpMyAdmin hoặc mysqldump. Các tham số chọn sân/giờ từ bảng chỉ để điền trước biểu mẫu; đăng nhập và transaction đặt sân vẫn được kiểm tra ở máy chủ.

### Tạo hoặc đặt lại admin bằng password_hash()

Migration hỗ trợ tài khoản admin; mật khẩu được lấy từ biến môi trường và lưu bằng password_hash(), đăng nhập dùng password_verify(). Trong PowerShell:

    $env:BADMINTON_ADMIN_PASSWORD = 'admin123'
    & 'C:\xampp\php\php.exe' 'D:\DaiHoc_MonHoc\Mon_Thu_6_WebOOP\BTL_nhom9\codeweb_qlisan\scripts\migrate_customer_portal.php' --set-admin
    Remove-Item Env:\BADMINTON_ADMIN_PASSWORD

Lệnh cập nhật chính tài khoản có username admin nếu đã tồn tại; không xóa hay thay id. Với bản dùng thực tế, nhập mật khẩu riêng thay cho mật khẩu minh họa.

Có thể thêm **--seed-demo** để tạo 3 sân pickleball cùng dịch vụ nước suối, thuê vợt pickleball và bóng pickleball. Chỉ thêm vào danh mục còn trống; không ghi đè danh mục đã có:

    & 'C:\xampp\php\php.exe' 'D:\DaiHoc_MonHoc\Mon_Thu_6_WebOOP\BTL_nhom9\codeweb_qlisan\scripts\migrate_customer_portal.php' --seed-demo

Sau khi đã có các cột tồn kho, xem trước việc đổi danh mục mẫu sang pickleball bằng:

    & 'C:\xampp\php\php.exe' 'D:\DaiHoc_MonHoc\Mon_Thu_6_WebOOP\BTL_nhom9\codeweb_qlisan\scripts\migrate_pickleball_catalog.php'

Thêm `--apply` vào lệnh trên để lưu. Công cụ chỉ đổi các sân/dịch vụ khớp dữ liệu mẫu, giữ mã, giá thuê, lịch đặt, thanh toán và lịch sử dịch vụ. Bóng pickleball mẫu có tồn kho bằng 0 và chưa từng được gọi sẽ bật theo dõi tồn kho; quản lý nhập số lượng thực tế tại **Kho hàng** trước khi khách có thể gọi bóng. Có thể chạy lại công cụ mà không tạo bản ghi trùng.

scripts/create_admin.php là công cụ CLI tương tác bổ sung để tạo tài khoản quản trị với mật khẩu riêng.

## Cấu trúc dự án

    codeweb_qlisan/
    ├── assets/css/
    │   ├── booking.css
    │   ├── dashboard.css
    │   ├── sport.css
    │   ├── style.css
    │   └── portal.css
    ├── assets/js/
    │   ├── auth.js
    │   ├── register.js
    │   └── timeline.js
    ├── assets/images/
    │   ├── pickleball-court.svg
    │   ├── pickleball.svg
    │   ├── payment-qr.png
    │   └── payment-qr-scan.png
    ├── assets/vendor/bootstrap/
    │   ├── bootstrap.min.css
    │   └── bootstrap.bundle.min.js
    ├── config/
    │   ├── .htaccess
    │   ├── app.php
    │   └── database.php
    ├── includes/
    │   ├── .htaccess
    │   ├── classes/
    │   │   ├── AuthManager.php
    │   │   ├── BookingManager.php
    │   │   ├── PaymentManager.php
    │   │   ├── ServiceInventoryManager.php
    │   │   └── MembershipManager.php
    │   ├── auth.php
    │   ├── functions.php
    │   ├── inventory_actions.php
    │   ├── loyalty_actions.php
    │   ├── membership_pricing.php
    │   ├── payment_proof_actions.php
    │   ├── report_data.php
    │   ├── booking_draft.php
    │   ├── booking_actions.php
    │   ├── service_actions.php
    │   ├── header.php
    │   └── footer.php
    ├── scripts/
    │   ├── .htaccess
    │   ├── create_admin.php
    │   ├── migrate_customer_portal.php
    │   ├── migrate_stock_payments.php
    │   ├── migrate_loyalty.php
    │   ├── migrate_pickleball_catalog.php
    │   └── migrate_membership_discounts.php
    ├── storage/
    │   └── payment-proofs/
    ├── .htaccess
    ├── bootstrap.php
    ├── database.sql
    ├── index.php
    ├── login.php
    ├── logout.php
    ├── register.php
    ├── account.php
    ├── explore.php
    ├── reserve.php
    ├── booking_checkout.php
    ├── customer_services.php
    ├── payment_proof_image.php
    ├── my_bookings.php
    ├── my_booking.php
    ├── loyalty.php
    ├── dashboard.php
    ├── courts.php
    ├── customers.php
    ├── bookings.php
    ├── booking_form.php
    ├── booking_view.php
    ├── booking_cancel.php
    ├── payment_proofs.php
    ├── schedule.php
    ├── services.php
    ├── inventory.php
    ├── service_orders.php
    ├── payment_create.php
    ├── reports.php
    ├── reports_export.php
    ├── rewards.php
    ├── users.php
    ├── setup.php
    ├── README.md
    └── TRINH_BAY_DO_AN.md

Một số máy đã có config/startup-backup do lần sửa khởi động trước; đây là bản lưu được bảo vệ bởi config/.htaccess và không tham gia luồng chạy.

## Bảo mật và kiểm tra lỗi

- Prepared statements cho dữ liệu nhập, CSRF cho thao tác thay đổi dữ liệu, escape HTML và kiểm tra quyền ở phía máy chủ.
- Mật khẩu băm, session đổi id khi đăng nhập, không hiển thị thông tin kết nối database trên giao diện.
- Gửi lại cùng phiếu nhập, yêu cầu dịch vụ hoặc ảnh chuyển khoản không làm tăng kho/ghi nhận thanh toán trùng. Duyệt ảnh lần hai không tạo khoản tiền thứ hai.
- Ghi điểm cùng transaction với khoản thanh toán; chạy lại migration điểm hoặc gửi lại thao tác không cộng điểm trùng.
- Ảnh giao dịch lưu trong storage/payment-proofs, không được truy cập trực tiếp qua web; chỉ chủ lượt đặt hoặc quản trị viên xem được qua payment_proof_image.php. Chỉ nhận ảnh JPG/PNG/WebP hợp lệ tối đa 5 MB và 8 triệu điểm ảnh.
- Các thư mục config/includes/scripts và file SQL không được đọc trực tiếp qua Apache.
- Nếu lỗi kết nối: kiểm tra MySQL đang chạy và cấu hình database.
- Nếu gặp 404: kiểm tra Alias/junction trỏ đúng thư mục BTL_nhom9\codeweb_qlisan và khởi động lại Apache sau khi sửa cấu hình.
- Nếu giao diện thiếu kiểu dáng: kiểm tra các file trong `assets/css/` và `assets/vendor/bootstrap/` đã được chép đầy đủ, sau đó nhấn Ctrl + F5. Các file giao diện được tải ngay tại localhost.
- Chi tiết lỗi kỹ thuật được ghi vào log PHP/Apache, không hiển thị truy vấn hay thông tin nhạy cảm cho khách.

## Ảnh minh họa sân

Ba sân thuộc cùng một khu và dùng chung ảnh chụp ba sân pickleball số 1–3 đã hoàn thiện tại Harry B. Anderson Tennis Center, tác giả GA Kevin, giấy phép CC0. Ảnh lưu tại `assets/images/courts/pickleball-venue-3-courts.jpg` và được dùng trên danh sách sân, trang đăng nhập và nền banner; nguồn, tác giả và giấy phép nằm trong `credits.json`. Khung ảnh ưu tiên phần dưới để giữ ba sân trong góc nhìn. Đây là ảnh minh họa để bố trí giao diện; có thể thay bằng ảnh sân thực tế sau. Nếu ảnh chưa được tải, website dùng hình sân pickleball có sẵn để giữ bố cục.

## Giữ sân và chờ thanh toán trong 10 phút

- Khách tạo lượt mới: **Chờ thanh toán**, lưu `payment_deadline_at` bằng giờ máy chủ cộng 10 phút. Tải lại trang không gia hạn.
- Gửi ảnh thành công: **Chờ xác nhận**, giữ lịch cho đến khi quản lý xử lý ảnh. Ảnh đang chờ duyệt chưa được tính là doanh thu.
- Quản lý duyệt đủ tiền sân: **Đã xác nhận**. Duyệt một phần: **Chờ thanh toán** phần còn lại, không tự hủy lượt đã thu tiền.
- Từ chối ảnh khi chưa thu khoản nào: **Chờ thanh toán** với 10 phút mới để khách gửi lại.
- Hết hạn mà chưa gửi ảnh, chưa có khoản thu và chưa phục vụ dịch vụ: **Hết hạn thanh toán**. Giải phóng khung giờ, hủy dịch vụ đang chờ và trả lượng hàng đã giữ vào kho trong cùng giao dịch. Lưu bản ghi và `expired_at` để tra cứu; không xóa lịch sử.
- Kiểm tra hạn trên máy chủ trước khi tải lịch, tạo/sửa lượt, gửi ảnh, thu tiền hoặc gọi/phục vụ dịch vụ. Bảng lịch đang mở cập nhật mỗi 10 giây và giữ các ô người dùng đang chọn nếu còn trống. Trang thanh toán cập nhật trạng thái mỗi 5 giây; đồng hồ lấy mốc giờ máy chủ. Việc trả lịch cho yêu cầu kế tiếp không phụ thuộc khách còn mở trang hay không.
- Nếu cần dọn bản ghi định kỳ ngay cả khi không có lượt truy cập, chạy CLI `scripts/expire_unpaid_bookings.php` mỗi phút bằng trình lập lịch của máy chủ. Luồng đặt sân vẫn tự kiểm tra và giải phóng đúng hạn khi có truy cập.
- Nâng cấp bản có sẵn: sao lưu và tạm dừng truy cập web, chạy `scripts/migrate_payment_holds.php`, chép đầy đủ mã nguồn mới, sau đó mở lại web. Không import `database.sql` vào database đang có dữ liệu. Migration giữ dữ liệu cũ và không gia hạn lại lượt đang chờ khi chạy lần nữa.

## Banner ảnh thật và chuyển động 3D

Ảnh sân nằm ở `assets/images/courts/`; ảnh vận động viên và nguồn nằm ở `assets/images/campaign/`. Banner dùng ảnh thật, bóng và lớp sân có chiều sâu; ảnh nổi tự chuyển động, nghiêng thêm khi rê chuột, và vẫn chuyển động trên điện thoại. Nút **Bật/Tắt hiệu ứng** điều khiển toàn bộ chuyển động và lưu lựa chọn trên trình duyệt. Nếu thiết bị bật giảm chuyển động, hiệu ứng mặc định tắt; người dùng vẫn có thể chủ động bật bằng nút này. Slogan là nội dung của website, không gán phát ngôn cho vận động viên.

Các ảnh hiện tại lấy từ Wikimedia Commons, giấy phép CC BY-SA 4.0; giữ thông tin tác giả, nguồn, giấy phép và ghi chú cắt ảnh trong các file JSON cùng thư mục. Mã tải ảnh `scripts/download_sports_photos.php` chỉ chạy từ CLI. Ảnh được lưu tại máy, nên website không phải tìm ảnh qua mạng mỗi lần khách mở trang.

## Cac chuc nang bo sung trong ban hoan thien

- Gia thue theo khung gio duoc tinh tai may chu, chia tung doan 30 phut; booking_form va cong dat khach cung dung cung bo tinh gia.
- Thoi han giu cho: 15 phut trong ngay, toi da 24 gio voi ngay tuong lai va khong vuot gio bat dau.
- Thanh toan: dat truoc 48 gio yeu cau toi thieu 50% tien san va toan bo dich vu; dat trong vong 48 gio yeu cau thanh toan du.
- Them lich co dinh theo thang, trang tong hop nhom lich; moi buoi la mot booking con.
- Them yeu cau hoan tien va trang Admin doi soat, ghi nhan phuong thuc/ma giao dich hoan.
- Them trang Google Maps va cau hinh dia chi/URL embed cho Admin.
- Them tro ly FAQ noi; day la tro ly huong dan co san, khong goi API AI.

Chay scripts/migrate_full_features.php sau khi sao luu database. Lich thang trong ban nay tao cac buoi rieng va tong hop cong no, nhung thanh toan/anh chuyen khoan chung phan bo tu dong cho ca nhom chua duoc trien khai. Can doi soat tung booking con. Khong coi ban nay la san sang thuong mai neu chua kiem thu tren du lieu sao luu.
