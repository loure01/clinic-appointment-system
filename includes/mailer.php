<?php
use PHPMailer\PHPMailer\PHPMailer;
use PHPMailer\PHPMailer\Exception;

require_once __DIR__ . '/PHPMailer/src/Exception.php';
require_once __DIR__ . '/PHPMailer/src/PHPMailer.php';
require_once __DIR__ . '/PHPMailer/src/SMTP.php';

function sendClinicPassEmail($ticket) {
    date_default_timezone_set('Asia/Manila');
    $mail = new PHPMailer(true);

    $passNumber    = str_pad($ticket['id'], 4, '0', STR_PAD_LEFT);
    $friendlyDate  = date('l, F j, Y', strtotime($ticket['date']));
    $paymentStatus = $ticket['payment_status'] ?? 'Pay at Clinic';
    $isReminder    = !empty($ticket['is_reminder']);

    $badgeText   = $isReminder ? 'APPOINTMENT REMINDER' : 'CONFIRMED CLINIC PASS';
    $introText   = $isReminder
        ? 'This is a friendly reminder of your upcoming consultation at Holy Clinic. Please arrive 10–15 minutes early and present this pass at the reception desk.'
        : 'Your consultation schedule is confirmed. Present this pass at the clinic reception desk upon arrival.';
    $subjectLine = $isReminder
        ? "Appointment Reminder: Pass #{$passNumber} ({$friendlyDate})"
        : "Clinic Pass #{$passNumber} - Confirmed ({$friendlyDate})";

    $protocol  = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? "https" : "http";
    $host      = $_SERVER['HTTP_HOST'];
    $magicLink = "{$protocol}://{$host}/patient/my_appointments?email=" . urlencode($ticket['email']);
    $gcalUrl   = "{$protocol}://{$host}/add_to_calendar.php?id=" . (int)$ticket['id'];

    // Exact Material UI EventAvailableOutlinedIcon SVG (white fill for the emerald button)
    $eventAvailableSvg = '<svg xmlns="http://www.w3.org/2000/svg" width="18" height="18" viewBox="0 0 24 24" fill="#ffffff"><path d="M16.53 11.06 15.47 10l-4.88 4.88-2.12-2.12-1.06 1.06L10.59 17l5.94-5.94zM19 3h-1V1h-2v2H8V1H6v2H5c-1.11 0-1.99.9-1.99 2L3 19c0 1.1.89 2 2 2h14c1.1 0 2-.9 2-2V5c0-1.1-.9-2-2-2zm0 16H5V8h14v11z"/></svg>';

    // Optional: check if you saved a PNG version in images/event-available.png (best for Gmail)
    $pngPath = __DIR__ . '/../images/event-available.png';
    $usePng  = file_exists($pngPath);

    $calendarIconHtml = "<img src='cid:event_available_icon' alt='' width='16' height='16' style='width: 16px; height: 16px; vertical-align: -3px; margin-right: 6px; display: inline-block; border: 0;'>";

    $htmlBody = "
    <div style='font-family: Segoe UI, Arial, sans-serif; max-width: 560px; margin: 0 auto; border: 1px solid #d1fae5; border-radius: 14px; overflow: hidden; background: #ffffff;'>
        <div style='background: #064e3b; color: #ffffff; padding: 24px; text-align: center;'>
            <div style='font-size: 12px; letter-spacing: 1px; color: #6ee7b7; font-weight: 700;'>{$badgeText}</div>
            <h1 style='margin: 6px 0 0 0; font-size: 26px;'>Pass #{$passNumber}</h1>
        </div>
        <div style='padding: 24px; color: #1e293b;'>
            <p style='margin-top: 0;'>Hi <strong>" . htmlspecialchars($ticket['patient']) . "</strong>,</p>
            <p style='color: #475569; font-size: 14px;'>{$introText}</p>
            
            <div style='background: #f8fafc; border: 1px dashed #10b981; border-radius: 10px; padding: 16px; margin: 20px 0;'>
                <table style='width: 100%; font-size: 14px; border-collapse: collapse;'>
                    <tr>
                        <td style='padding: 6px 0; color: #64748b;'>Specialist</td>
                        <td style='padding: 6px 0; text-align: right; font-weight: 700;'>" . htmlspecialchars($ticket['doctor']) . "</td>
                    </tr>
                    <tr>
                        <td style='padding: 6px 0; color: #64748b;'>Department</td>
                        <td style='padding: 6px 0; text-align: right; font-weight: 600; color: #059669;'>" . htmlspecialchars($ticket['dept']) . "</td>
                    </tr>
                    <tr>
                        <td style='padding: 6px 0; color: #64748b;'>Date</td>
                        <td style='padding: 6px 0; text-align: right; font-weight: 700;'>{$friendlyDate}</td>
                    </tr>
                    <tr>
                        <td style='padding: 6px 0; color: #64748b;'>Time Slot</td>
                        <td style='padding: 6px 0; text-align: right; font-weight: 700;'>" . htmlspecialchars($ticket['time']) . " (1 hr)</td>
                    </tr>
                    <tr>
                        <td style='padding: 10px 0 0 0; border-top: 1px solid #e2e8f0; color: #064e3b; font-weight: 700;'>Consultation Fee</td>
                        <td style='padding: 10px 0 0 0; border-top: 1px solid #e2e8f0; text-align: right; font-weight: 800; color: #064e3b;'>₱" . number_format($ticket['amount'], 2) . " (" . htmlspecialchars($paymentStatus) . ")</td>
                    </tr>
                </table>
            </div>

            <div style='text-align: center; margin-top: 24px;'>
                <a href='{$gcalUrl}' style='display: inline-block; background: #059669; color: #ffffff; text-decoration: none; padding: 12px 20px; border-radius: 8px; font-weight: 700; font-size: 14px; margin: 4px;'>
                    {$calendarIconHtml}Add to Google Calendar
                </a>
                <a href='{$magicLink}' style='display: inline-block; background: #ffffff; color: #064e3b; border: 1px solid #064e3b; text-decoration: none; padding: 11px 20px; border-radius: 8px; font-weight: 700; font-size: 14px; margin: 4px;'>
                    Manage / Cancel Visit
                </a>
            </div>
        </div>
        <div style='background: #f1f5f9; padding: 14px; text-align: center; font-size: 12px; color: #64748b;'>
            Need to cancel? Use the button above at least 2 hours before your scheduled time.
        </div>
    </div>";

    try {
        $mail->SMTPOptions = [
            'ssl' => [
                'verify_peer' => false,
                'verify_peer_name' => false,
                'allow_self_signed' => true
            ]
        ];

        $mail->isSMTP();
        $mail->Host       = 'smtp.gmail.com';
        $mail->SMTPAuth   = true;
        $mail->Username   = 'christemae.castillon@hcdc.edu.ph';
        $mail->Password   = 'xybfxckixrkezxtc';
        $mail->SMTPSecure = PHPMailer::ENCRYPTION_STARTTLS;
        $mail->Port       = 587;

        $mail->setFrom('christemae.castillon@hcdc.edu.ph', 'Clinic Appointment System');
        $mail->addAddress($ticket['email'], $ticket['patient']);

        // Embeds PNG if available, otherwise embeds the EventAvailableOutlined SVG directly from string
        if ($usePng) {
            $mail->addEmbeddedImage($pngPath, 'event_available_icon', 'event-available.png', 'base64', 'image/png');
        } else {
            $mail->addStringEmbeddedImage($eventAvailableSvg, 'event_available_icon', 'event-available.svg', 'base64', 'image/svg+xml');
        }

        $mail->isHTML(true);
        $mail->Subject = $subjectLine;
        $mail->Body    = $htmlBody;

        return $mail->send();
    } catch (Exception $e) {
        return false;
    }
}
?>