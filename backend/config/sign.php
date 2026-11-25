<?php
// config/sign.php
return [
    // 二维码有效期（秒）
    'qrcode_expire' => 88,
    // 加密密钥
    'encrypt_key' => env('sign.encrypt_key', 'a3f5d789e1b4c6a2f8e0d9c7b5a3f1e6d8c4a2f7e9b5d1a3c8e6f4a2d9b7c5'),
    // 加密向量
    'encrypt_iv' => env('sign.encrypt_iv', '2e7c9a1f5b8d3e6a0c4f8b2d6a9e1c5f'),
];