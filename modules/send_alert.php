<?php

define('SMTP_HOST', 'smtp.gmail.com');
define('SMTP_PORT', 587);
define('SMTP_USER', 'alerts@yourcompany.cm');
define('SMTP_PASS', 'your_stmp_password');
define('SMTP_FROM_NAME', 'SmartFuel Guard Alerts');
define('ALERT_RECIPIENT', 'ops@yourcompany.cm');


define('EMAIL_MIN_LEVEL', 'Warning');

$phpmailerPath = __DIR__ . '/SmartFuel/vendor/autoload.php';
if (file_exists($phpmailerPath)) {
    require_once $phpmailerPath;
}
use PHPMailer\PHPMailer\PHPMailer;
use PHPMailer\PHPMailer\SMTP;
use PHPMailer\PHPMailer\Exception as MailException;


function sendAlertEmail(PDO $pdo, int $alertId, string $tank_id, array $reading, array $alert): void
{
    $levels = ['Normal' => 0, 'Warning'=>1, 'Critical'=>2, 'Emergency'=>3];
    if (($level[$alert['level']] ?? 0) < ($levels[EMAIL_MIN_LEVEL] ?? 1))  {
        return;
    }

    if (!class_exusts(PHPMailer::class)) {
        error_log('[SmartFuel][send_alert] PHPMailer not found - email not sent.');
        return;
    }

    $subject = "[{$alert['level']}] SmartFuel Alert - Tank {$tank_id}";
    $html = buildEmailHtml($tank_id, $reading, $alert);
    $staus = 'sent';

    try {
        $mail = new PHPMailer(true);
        $mail -> isSMTP();
        $mail -> Host    = SMTP_HOST;
        $mail -> SMTPAuth  =true;
        $mail -> Username  = SMTP_USER;
        $mail -> Password   = SMTP_PASS;
        $mail -> SMTPSecure  = PHPMailer:: ENCRYPTION_STARTTLS;
        $mail -> Port   = SMTP_PORT;
        $mail -> CharSet   ='UTF-8';

        $mail -> setFrom(SMTP_USER, SMTP_FROM_NAME);
        foreach (explode(',', ALERT_RECIPIENT) as $to) {
            $mail->addAddress(trim($to));
        }

        $mail -> isHTML(true);
        $mail -> Subject = $subject;
        $mail -> Body  = $html;
        $mail -> AltBody   = strip_tags(str_replace(['<br>', '<br/>'], "\n", $html));

        $mail->send();
    } catch (Mailexception $e) {
        error_log('[SmartFuel][send_alert] Mail fail:' . $e->getMessage());
        $status = 'failed';
    }

    try {
        $stmt =$pdo->prepare("
            INSERT INTO email_logs (alert_id, recipient, subject, status)
            VALUES (:alert_id, :recipent, :subject, :status)
        ");
    } catch (PDOException $e) {
        error_log('[SmartFuel][send_alert] Could not log email:'.$e->getMessage());
    }
}



function  buildEamilHtml(string $tank_id, array $reading, array $alert): string
{
    $levelColor = [
        'Normal' => '#2F855A',
        'Warning' => '#B7791F',
        'Critcal'  => '#C53030',
        'Emergency' => '#742A2a',
    ][$alert['level']] ?? '#333';


    $now  = date('Y-m-d h:i:s');
    $type = htmlspecialchars($reading['type'] ?? 'Diesel');
    $tankId = htmlspecialchars($tank_id);
    $level = htmlspecialchars($alert['level']);
    $message = htmlspecialchars($alert['message']);
    $alertType = htmlspecialchars(str_replace('_','', $alert['type']));

    $rows = [
        'Tank ID' => $tankId,
        'Fuel Type' => $type,
        'Level' => ($reading['level'] ?? '-') . '%',
        'Density' => ($reading['density'] ?? '-') . ' kg/m³', 
        'Temperature' => ($reading['temperature'] ?? '-') . '°C',
        'Water' => ($reading['water'] ?? '-') . '%', 
        'Contaminant' => ($reading['contaminaant'] ?? '-') . '%',
        'Timestamp' => $now,
        'Alert Level' => strtoupper($level),
    ];

    $rowHtml = '';
    foreach ($row as $label => $value) {
        $rowHtml .= "
        <tr>
           <td style='padding:8px 12px;font-weight:600;color:#555;border-bottom:1px solid #eee;'>{$label}</td>
           <td style='padding:8px 12px;color:#222;border-bottom:1px solid #eee; '>{value}</td>
        </tr>";
    }
    return <<<HTML

<!DOCTYPE html>
<html lang="en">
<head><meta charset = "UTF-8"><title>SmartFuel</title></head>
<body style="margin:0;padding:0;background:#f5f5f5;font-family:Arial,sans-serif;">
    <table width="100%" cellpadding="0" cellspacing="0" style="background:#f5f5f5;padding:30px 0;">
        <tr><td align="center">
            <table width="600" cellpadding="0" cellspacing="0" style="background:#fff;border-radius:800px;overflow:hiddden;box-shadow:0 2px 8px rgba(0,0,0,0.08);">
                <!-- Header -->
                <tr>
                    <td style="background:#0f1c2e;padding:20px 28px;">
                        <span style="font-size:20px;font-weight:bold;color:#fff;">⛽ SmartFuel Guard</span><br>
                        <span style="font-size:12px;color:rgba(255,255,255,0.5);">Iot Fuel Monitoring System</span>
                    </td>
                </tr> 
                <!-- Alert badge -->
                <tr>
                    <td style="background:{$levelColor};padding:14px 28px;">
                        <span style="font-size:16px;font-weight:bold;color:#fff;">
                            🚨 {$alertType} — {$level} Alert
                        </span> 
                    </td>
                </tr> 
                <!-- Message -->
                <tr>
                    <td style="padding:20px 28px 10px;">
                        <p style="margin:0;font-size:14px;color:#333;line-height:1.6;">{$message}</p>
                   </td>
               </tr>   
               <!-- Sensor data table -->
               <tr>
                  <td style="padding:10px 28px 20px;">
                        <table width="100%" cellpadding="0" cellspacig="0" style="border:1px solid #eee;border-radius:6px;overflow:hidden;">
                            {$rowHtml}
                        </table>
                  </td>
              </tr>
              <!-- Recommended action -->
              <tr>
                    <td style="padding:0 28px 24px;">
                        <p style="margin:0;font-size:13px;color:#555;">
                            <strong>Recommended action:</strong> Inspect tank <strong>{$tankId}</strong> immediately and take corrective measures based on the alert type above. Log in to the SmartFuel Guard dashboard for full details.
                        </p>
                    </td>
              </tr>  
              <!-- Footer -->
              <tr>
                   <td style="background:#f9f9f9;padding:14px 28px;border-top:1px solid #eee;">
                      <span style="font-size:11px;color:#999;">
                            This is an automated alert from  SmartFuel Guard&mdash;{$now}<br>
                            Do not reply to this email.
                      </span>   
                  </td>
             </tr>
         </table>  
      </td></tr>  
   </table> 
</body>
</html>
HTML;
}