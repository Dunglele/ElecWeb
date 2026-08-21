<?php
if(isset($_FILES['avatar'])){
    $f=$_FILES['avatar'];
    if($f['error']=== 0){
        $ext= pathinfo($f['name'], PATHINFO_EXTENSION);
        $allowed=['jpg','jpeg','png','gif'];
        if(!in_array(strtolower($ext),$allowed)){
            echo "Chi cho phep anh.";
            exit;
        }
        $target='uploads/'.time() . "_" . basename($f['name']);
        if(move_uploaded_file($f['tmp_name'],$target)){
            echo "Upload thanh cong! <br>";
            echo "<img src='$target' style='max-width:300px;'>";
        }else echo "Khong the di chuyen file";
            exit;
    }else echo "Loi upload: " .$f['error'];
    
    }else echo "Khong co file duoc gui";
?>

