<?php
// Copy this file to config/mail.local.php and fill in your own SMTP details.
// For Gmail, create a Google App Password; do NOT use your normal Gmail password.
return [
    'host' => 'smtp.gmail.com',
    'port' => 587,
    'username' => 'your-email@gmail.com',
    'password' => 'YOUR_16_CHARACTER_GOOGLE_APP_PASSWORD',
    'from' => 'your-email@gmail.com',
];
