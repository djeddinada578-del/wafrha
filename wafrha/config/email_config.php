<?php



define('MAIL_HOST', 'smtp.gmail.com');  
define('MAIL_PORT', 587);
define('MAIL_USERNAME', 'djeddinada578@gmail.com');  
define('MAIL_PASSWORD', 'ehfr ypsh jbiv mxwq');      
define('MAIL_FROM', 'noreply@wafrha.dz');
define('MAIL_FROM_NAME', 'Wafrha.dz');


// Include PHPMailer if present
if (file_exists(__DIR__ . '/../PHPMailer/PHPMailer.php')) {
    require_once __DIR__ . '/../PHPMailer/Exception.php';
    require_once __DIR__ . '/../PHPMailer/PHPMailer.php';
    require_once __DIR__ . '/../PHPMailer/SMTP.php';
}


function sendEmailSimple($to, $subject, $message, $html = true) {
    // Try sending with PHPMailer (SMTP) if available, otherwise fallback to mail()
    try {
        if (class_exists('PHPMailer\\PHPMailer\\PHPMailer')) {
            $mail = new \PHPMailer\PHPMailer\PHPMailer(true);
            // Server settings
            $mail->isSMTP();
            $mail->Host = MAIL_HOST;
            $mail->SMTPAuth = true;
            $mail->Username = MAIL_USERNAME;
            $mail->Password = MAIL_PASSWORD;
            $mail->SMTPSecure = PHPMailer\PHPMailer\PHPMailer::ENCRYPTION_STARTTLS;
            $mail->SMTPAutoTLS = true;
            $mail->Port = MAIL_PORT;
            $mail->CharSet = 'UTF-8';
            $mail->Encoding = 'base64';

            // Recipients
            $mail->setFrom(MAIL_USERNAME, MAIL_FROM_NAME);
            $mail->addReplyTo(MAIL_FROM, MAIL_FROM_NAME);
            $mail->addAddress($to);
            $mail->Sender = MAIL_USERNAME;

            // Content
            $mail->isHTML($html);
            $mail->Subject = $subject;
            $mail->Body = $message;
            if (!$html) {
                $mail->AltBody = strip_tags($message);
            }

            $mail->send();
            error_log("PHPMailer: Email sent successfully to: $to");
            return true;
        }
    } catch (Exception $e) {
        error_log('PHPMailer send error: ' . $e->getMessage());
        $GLOBALS['lastEmailError'] = $e->getMessage();
        // fall through to fallback
    }

    // Fallback to PHP mail()
    $headers = "MIME-Version: 1.0\r\n";
    if ($html) {
        $headers .= "Content-type: text/html; charset=UTF-8\r\n";
    }
    $headers .= "From: " . MAIL_FROM_NAME . " <" . MAIL_FROM . ">\r\n";
    $headers .= "Reply-To: " . MAIL_FROM . "\r\n";

    error_log("Fallback mail(): Sending email to: $to, Subject: $subject");
    $result = mail($to, $subject, $message, $headers);
    if ($result) {
        error_log("Fallback mail(): Email sent successfully to: $to");
        return true;
    } else {
        error_log("Fallback mail(): Failed to send email to: $to");
        $GLOBALS['lastEmailError'] = 'Fallback mail() failed';
        return false;
    }
}

function getLastEmailError() {
    return $GLOBALS['lastEmailError'] ?? '';
}

function getOrderConfirmationEmail($order, $buyer) {
    $final_price = number_format($order['total_price'] ?? 0, 2);
    $product_name = htmlspecialchars($order['product_name'] ?? '');
    $quantity = intval($order['quantity'] ?? 1);
    $confirmed_at = $order['confirmed_at'] ? date('Y-m-d H:i', strtotime($order['confirmed_at'])) : date('Y-m-d H:i');

    return "<html dir='rtl'><body style='font-family: Arial, sans-serif; direction: rtl;'>
        <h2>تم تأكيد طلبك</h2>
        <p>مرحباً " . htmlspecialchars($buyer['first_name'] ?? '') . "،</p>
        <p>تم تأكيد طلبك للمنتج: <strong>" . $product_name . "</strong></p>
        <p>الكمية: " . $quantity . "</p>
        <p>المبلغ الإجمالي: " . $final_price . " دج</p>
        <p>تاريخ التأكيد: " . $confirmed_at . "</p>
        <p>شكراً لتسوقك معنا.</p>
    </body></html>";
}

function getOrderRejectionEmail($order, $buyer, $reason) {
    $final_price = number_format($order['total_price'] ?? 0, 2);

    return "<html dir='rtl'><body style='font-family: Arial, sans-serif; direction: rtl;'>
        <h2>تم رفض طلبك</h2>
        <p>مرحباً " . htmlspecialchars($buyer['first_name'] ?? '') . "،</p>
        <p>نأسف لإبلاغك أنه تعذّر تأكيد طلبك.</p>
        <p>سبب الرفض: " . nl2br(htmlspecialchars($reason)) . "</p>
        <p>المبلغ: " . $final_price . " دج</p>
    </body></html>";
}

function getNewOrderNotificationEmail($order, $seller) {
    $final_price = number_format($order['total_price'] ?? 0, 2);

    return "<html dir='rtl'><body style='font-family: Arial, sans-serif; direction: rtl;'>
        <h2>طلب جديد</h2>
        <p>استقبلت طلباً جديداً من " . htmlspecialchars($order['buyer_first'] . ' ' . $order['buyer_last']) . "</p>
        <p>المنتج: " . htmlspecialchars($order['product_name']) . "</p>
        <p>الكمية: " . intval($order['quantity']) . "</p>
        <p>المبلغ: " . $final_price . " دج</p>
        <p>تفقد لوحة التحكم لتأكيد الطلب.</p>
    </body></html>";
}

?>
