<?php
if ($_SERVER["REQUEST_METHOD"] === 'POST') {
$hoten= htmlspecialchars(trim($_POST['hoten']?? ''));
$email= htmlspecialchars(trim($_POST['email']?? ''));
$phone= htmlspecialchars(trim($_POST['phone']?? ''));
echo "Ho ten: $hoten<br>Email: $email<br>Phone: $phone";
} else echo "Phai gui bang POST. ";
?>