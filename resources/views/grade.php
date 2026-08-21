<?php
if(isset($_POST['score'])) {
$s=(float)$_POST['score'];
if($s >= 8) $rank= "Gioi";
elseif($s >= 6.5) $rank= "Kha";
elseif($s >= 5) $rank= "Trung binh";
else $rank= "Yeu";
echo "Diem: $s -Xep Loai: $rank";
}else echo "Chua gui diem.";

?>