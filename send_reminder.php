<?php
use PHPMailer\PHPMailer\PHPMailer;
use PHPMailer\PHPMailer\SMTP;
use PHPMailer\PHPMailer\Exception;

require __DIR__ . '/PHPMailer/src/Exception.php';
require __DIR__ . '/PHPMailer/src/PHPMailer.php';
require __DIR__ . '/PHPMailer/src/SMTP.php';

/**
 * sendOverdueReminder()
 * Sends an email reminder to a member.
 *
 * @param string $to_email   Recipient email
 * @param string $to_name    Recipient full name
 * @param string $book_title Book title
 * @param string $due_date   Due date (Y-m-d)
 * @param bool   $is_overdue TRUE = already overdue, FALSE = due soon reminder
 * @return array ['success' => bool, 'message' => string]
 */
function sendOverdueReminder($to_email, $to_name, $book_title, $due_date, $is_overdue = false) {
    // ── Gmail credentials ─────────────────────────────────────────
    $gmail_address  = 'destrizashinejakes@gmail.com'; // sender Gmail
    $gmail_app_pass = 'uypg kniw bzan mdfu'; // ← ilisan (walay spaces)
    // ─────────────────────────────────────────────────────────────

    // Tangtangon ang spaces kung naay naka-copy nga spaces
    $gmail_app_pass = str_replace(' ', '', $gmail_app_pass);

    $mail = new PHPMailer(true);

    try {
        // Server settings
        $mail->isSMTP();
        $mail->Host       = 'smtp.gmail.com';
        $mail->SMTPAuth   = true;
        $mail->Username   = $gmail_address;
        $mail->Password   = $gmail_app_pass;
        $mail->SMTPSecure = PHPMailer::ENCRYPTION_STARTTLS;
        $mail->Port       = 587;

        // Recipients
        $mail->setFrom($gmail_address, 'BookSphere Library');
        $mail->addAddress($to_email, $to_name);

        // Content
        $mail->isHTML(true);

        $formatted_due = date('F j, Y', strtotime($due_date));

        if ($is_overdue) {
            $days_overdue = (int)((strtotime(date('Y-m-d')) - strtotime($due_date)) / (60 * 60 * 24));
            $mail->Subject = '⚠️ Overdue Book Notice — BookSphere Library';
            $mail->Body    = "
            <div style='font-family:Arial,sans-serif;max-width:580px;margin:0 auto;background:#fff;border:1px solid #e2e8f0;border-radius:12px;overflow:hidden;'>
                <div style='background:linear-gradient(135deg,#c62828,#e53935);padding:28px 32px;text-align:center;'>
                    <h1 style='color:#fff;margin:0;font-size:22px;'>⚠️ Overdue Book Notice</h1>
                    <p style='color:rgba(255,255,255,0.85);margin:8px 0 0;font-size:14px;'>BookSphere Library Management System</p>
                </div>
                <div style='padding:28px 32px;'>
                    <p style='font-size:16px;color:#1e293b;margin-top:0;'>Hi <strong>" . htmlspecialchars($to_name) . "</strong>,</p>
                    <p style='color:#475569;line-height:1.6;'>Your borrowed book is <strong style='color:#c62828;'>overdue by $days_overdue day(s)</strong>. Please return it to the library as soon as possible to avoid further penalties.</p>
                    <div style='background:#fff5f5;border:1.5px solid #fecaca;border-radius:10px;padding:16px 20px;margin:20px 0;'>
                        <p style='margin:0 0 6px;font-size:13px;color:#94a3b8;text-transform:uppercase;letter-spacing:.5px;'>Book Details</p>
                        <p style='margin:0 0 4px;font-size:16px;font-weight:700;color:#1e293b;'>" . htmlspecialchars($book_title) . "</p>
                        <p style='margin:0;font-size:14px;color:#c62828;'>Due Date: <strong>$formatted_due</strong></p>
                    </div>
                    <p style='color:#475569;font-size:14px;line-height:1.6;'>Please visit the library immediately to return the book. Continued delays may result in your account being placed on hold.</p>
                </div>
                <div style='background:#f8fafc;padding:16px 32px;text-align:center;border-top:1px solid #e2e8f0;'>
                    <p style='color:#94a3b8;font-size:12px;margin:0;'>BookSphere Library System &nbsp;|&nbsp; This is an automated message.</p>
                </div>
            </div>";
            $mail->AltBody = "Hi $to_name, your book '$book_title' is overdue by $days_overdue day(s). Due date was $formatted_due. Please return it immediately.";
        } else {
            $mail->Subject = '📚 Reminder: Your Book is Due Soon — BookSphere Library';
            $mail->Body    = "
            <div style='font-family:Arial,sans-serif;max-width:580px;margin:0 auto;background:#fff;border:1px solid #e2e8f0;border-radius:12px;overflow:hidden;'>
                <div style='background:linear-gradient(135deg,#1a1a2e,#4e6ef2);padding:28px 32px;text-align:center;'>
                    <h1 style='color:#fff;margin:0;font-size:22px;'>📚 Book Due Soon Reminder</h1>
                    <p style='color:rgba(255,255,255,0.85);margin:8px 0 0;font-size:14px;'>BookSphere Library Management System</p>
                </div>
                <div style='padding:28px 32px;'>
                    <p style='font-size:16px;color:#1e293b;margin-top:0;'>Hi <strong>" . htmlspecialchars($to_name) . "</strong>,</p>
                    <p style='color:#475569;line-height:1.6;'>This is a friendly reminder that your borrowed book is <strong style='color:#f59e0b;'>due tomorrow</strong>. Please make sure to return it on time.</p>
                    <div style='background:#fffbeb;border:1.5px solid #fde68a;border-radius:10px;padding:16px 20px;margin:20px 0;'>
                        <p style='margin:0 0 6px;font-size:13px;color:#94a3b8;text-transform:uppercase;letter-spacing:.5px;'>Book Details</p>
                        <p style='margin:0 0 4px;font-size:16px;font-weight:700;color:#1e293b;'>" . htmlspecialchars($book_title) . "</p>
                        <p style='margin:0;font-size:14px;color:#d97706;'>Due Date: <strong>$formatted_due</strong></p>
                    </div>
                    <p style='color:#475569;font-size:14px;line-height:1.6;'>Returning on time keeps your account in good standing. Thank you for being a responsible library member!</p>
                </div>
                <div style='background:#f8fafc;padding:16px 32px;text-align:center;border-top:1px solid #e2e8f0;'>
                    <p style='color:#94a3b8;font-size:12px;margin:0;'>BookSphere Library System &nbsp;|&nbsp; This is an automated message.</p>
                </div>
            </div>";
            $mail->AltBody = "Hi $to_name, your book '$book_title' is due tomorrow ($formatted_due). Please return it on time.";
        }

        $mail->send();
        return ['success' => true, 'message' => 'Email sent successfully.'];

    } catch (Exception $e) {
        return ['success' => false, 'message' => $mail->ErrorInfo];
    }
}
?>
