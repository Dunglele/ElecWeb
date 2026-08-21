<?php
// Khởi tạo biến thông báo
$message = "";

// Xử lý dữ liệu khi người dùng gửi Form (POST Request)
if ($_SERVER["REQUEST_METHOD"] == "POST") {
    $name = htmlspecialchars($_POST['name']);
    $email = htmlspecialchars($_POST['email']);
    
    // Trong dự án thực tế, bạn sẽ lưu dữ liệu vào Database hoặc gửi Email ở bước này.
    // Ở đây, chúng ta chỉ hiển thị thông báo thành công.
    $message = "<div class='alert alert-success alert-dismissible fade show' role='alert'>
                    Cảm ơn <strong>$name</strong>! Chúng tôi đã nhận được thông tin từ email <em>$email</em> và sẽ liên hệ lại sớm.
                    <button type='button' class='btn-close' data-bs-dismiss='alert' aria-label='Close'></button>
                </div>";
}
?>

<!DOCTYPE html>
<html lang="vi">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Sản Phẩm XYZ - Landing Page Mẫu</title>
    <!-- Tích hợp Bootstrap 5 CSS -->
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <style>
        .hero-section {
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            color: white;
            padding: 100px 0;
            text-align: center;
        }
        .feature-icon {
            font-size: 2.5rem;
            color: #764ba2;
            margin-bottom: 15px;
        }
    </style>
</head>
<body>

    <!-- Navbar -->
    <nav class="navbar navbar-expand-lg navbar-light bg-light shadow-sm sticky-top">
        <div class="container">
            <a class="navbar-brand fw-bold text-primary" href="/">SảnPhẩmXYZ</a>
            <button class="navbar-toggler" type="button" data-bs-toggle="collapse" data-bs-target="#navbarNav">
                <span class="navbar-toggler-icon"></span>
            </button>
            <div class="collapse navbar-collapse" id="navbarNav">
                <ul class="navbar-nav ms-auto">
                    <li class="nav-item"><a class="nav-link" href="#features">Tính năng</a></li>
                    <li class="nav-item"><a class="nav-link" href="#contact">Liên hệ</a></li>
                </ul>
            </div>
        </div>
    </nav>

    <!-- Hero Section -->
    <header class="hero-section">
        <div class="container">
            <h1 class="display-4 fw-bold">Giải Pháp Tối Ưu Cho Doanh Nghiệp</h1>
            <p class="lead mt-3 mb-4">Tăng hiệu suất làm việc của bạn lên 300% với nền tảng của chúng tôi.</p>
            <a href="#contact" class="btn btn-light btn-lg rounded-pill px-5 shadow">Nhận Tư Vấn Ngay</a>
        </div>
    </header>

    <!-- Tính năng nổi bật -->
    <section id="features" class="py-5">
        <div class="container">
            <h2 class="text-center mb-5 fw-bold">Tại Sao Chọn Chúng Tôi?</h2>
            <div class="row text-center">
                <div class="col-md-4 mb-4">
                    <div class="card h-100 border-0 shadow-sm p-4">
                        <div class="feature-icon">🚀</div>
                        <h4>Tốc độ cao</h4>
                        <p class="text-muted">Hệ thống được tối ưu hóa để mang lại trải nghiệm mượt mà và nhanh chóng nhất.</p>
                    </div>
                </div>
                <div class="col-md-4 mb-4">
                    <div class="card h-100 border-0 shadow-sm p-4">
                        <div class="feature-icon">🔒</div>
                        <h4>Bảo mật tuyệt đối</h4>
                        <p class="text-muted">Dữ liệu của bạn được mã hóa và bảo vệ bằng công nghệ tiên tiến nhất.</p>
                    </div>
                </div>
                <div class="col-md-4 mb-4">
                    <div class="card h-100 border-0 shadow-sm p-4">
                        <div class="feature-icon">💡</div>
                        <h4>Dễ sử dụng</h4>
                        <p class="text-muted">Giao diện trực quan, không yêu cầu kiến thức kỹ thuật để bắt đầu.</p>
                    </div>
                </div>
            </div>
        </div>
    </section>

    <!-- Form Liên hệ -->
    <section id="contact" class="bg-light py-5">
        <div class="container">
            <div class="row justify-content-center">
                <div class="col-md-6">
                    <div class="card shadow border-0 p-4">
                        <h3 class="text-center mb-4">Đăng Ký Nhận Thông Tin</h3>
                        
                        <!-- Hiển thị thông báo PHP nếu có -->
                        <?= $message; ?>

                        <form method="POST" action="<?php echo htmlspecialchars($_SERVER["PHP_SELF"]); ?>">
                            <div class="mb-3">
                                <label for="name" class="form-label">Họ và Tên</label>
                                <input type="text" class="form-control" id="name" name="name" required placeholder="Nhập tên của bạn">
                            </div>
                            <div class="mb-3">
                                <label for="email" class="form-label">Địa chỉ Email</label>
                                <input type="email" class="form-control" id="email" name="email" required placeholder="name@example.com">
                            </div>
                            <button type="submit" class="btn btn-primary w-100 rounded-pill">Gửi Yêu Cầu</button>
                        </form>
                    </div>
                </div>
            </div>
        </div>
    </section>

    <!-- Footer -->
    <footer class="bg-dark text-white text-center py-4">
        <div class="container">
            <p class="mb-0">&copy; <?php echo date("Y"); ?> SảnPhẩmXYZ. All rights reserved.</p>
        </div>
    </footer>

    <!-- Tích hợp Bootstrap 5 JS -->
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>