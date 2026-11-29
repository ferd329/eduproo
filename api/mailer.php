<?php
// ============================================================
// MAILER – Gmail SMTP nativo (sin PHPMailer, sin Composer)
// Usa stream_socket_client + STARTTLS, disponible en PHP 7+
// ============================================================
require_once __DIR__ . '/config.php';

class Mailer {

    // ── Envío con SMTP + STARTTLS ─────────────────────────
    public function send(string $to, string $toName, string $subject, string $html, ?array $attachment = null): bool {
        $host = MAIL_HOST;
        $port = MAIL_PORT;
        $user = MAIL_USERNAME;
        $pass = str_replace(' ', '', MAIL_PASSWORD); // quitar espacios del app-password
        $from = MAIL_FROM;
        $fromName = MAIL_FROM_NAME;

        $ctx = stream_context_create([
            'ssl' => [
                'verify_peer'      => true,
                'verify_peer_name' => true,
            ]
        ]);

        $sock = @stream_socket_client("tcp://{$host}:{$port}", $errno, $errstr, 15,
                    STREAM_CLIENT_CONNECT, $ctx);
        if (!$sock) {
            error_log("[Mailer] No se pudo conectar a {$host}:{$port} – {$errstr} ({$errno})");
            return false;
        }

        $log = [];
        $r = function() use ($sock, &$log) {
            $l = fgets($sock, 1024);
            $log[] = 'S: ' . trim($l);
            return $l;
        };
        $w = function($cmd) use ($sock, &$log) {
            $log[] = 'C: ' . trim($cmd);
            fputs($sock, $cmd . "\r\n");
        };

        $r();                             // Saludo del servidor
        $w("EHLO localhost");
        while (true) { $l = $r(); if ($l[3] === ' ') break; } // leer multi-línea EHLO
        $w("STARTTLS");
        $r();

        // Upgrade TLS
        if (!stream_socket_enable_crypto($sock, true, STREAM_CRYPTO_METHOD_TLS_CLIENT)) {
            error_log("[Mailer] STARTTLS falló");
            fclose($sock);
            return false;
        }

        $w("EHLO localhost");
        while (true) { $l = $r(); if ($l[3] === ' ') break; }
        $w("AUTH LOGIN");
        $r();
        $w(base64_encode($user));
        $r();
        $w(base64_encode($pass));
        $resp = $r();

        if (substr(trim($resp), 0, 3) !== '235') {
            error_log("[Mailer] AUTH failed: " . trim($resp));
            fclose($sock);
            return false;
        }

        $w("MAIL FROM:<{$from}>");
        $r();
        $w("RCPT TO:<{$to}>");
        $r();
        $w("DATA");
        $r();

        $subjectEncoded = '=?UTF-8?B?' . base64_encode($subject) . '?=';
        $msg  = "From: =?UTF-8?B?" . base64_encode($fromName) . "?= <{$from}>\r\n";
        $msg .= "To: =?UTF-8?B?" . base64_encode($toName) . "?= <{$to}>\r\n";
        $msg .= "Subject: {$subjectEncoded}\r\n";
        $msg .= "MIME-Version: 1.0\r\n";
        if ($attachment === null) {
            $msg .= "Content-Type: text/html; charset=UTF-8\r\n";
            $msg .= "Content-Transfer-Encoding: base64\r\n";
            $msg .= "\r\n";
            $msg .= chunk_split(base64_encode($html), 76, "\r\n");
        } else {
            $boundary = '=_EduPro_' . bin2hex(random_bytes(12));
            $filename = preg_replace('/[^A-Za-z0-9._-]/', '_', basename((string)($attachment['filename'] ?? 'adjunto.pdf')));
            $mimeType = preg_match('/^[A-Za-z0-9.+-]+\/[A-Za-z0-9.+-]+$/', (string)($attachment['mimeType'] ?? ''))
                ? $attachment['mimeType']
                : 'application/octet-stream';
            $content = (string)($attachment['content'] ?? '');
            $msg .= "Content-Type: multipart/mixed; boundary=\"{$boundary}\"\r\n\r\n";
            $msg .= "--{$boundary}\r\n";
            $msg .= "Content-Type: text/html; charset=UTF-8\r\n";
            $msg .= "Content-Transfer-Encoding: base64\r\n\r\n";
            $msg .= chunk_split(base64_encode($html), 76, "\r\n");
            $msg .= "--{$boundary}\r\n";
            $msg .= "Content-Type: {$mimeType}; name=\"{$filename}\"\r\n";
            $msg .= "Content-Transfer-Encoding: base64\r\n";
            $msg .= "Content-Disposition: attachment; filename=\"{$filename}\"\r\n\r\n";
            $msg .= chunk_split(base64_encode($content), 76, "\r\n");
            $msg .= "--{$boundary}--\r\n";
        }
        $msg .= "\r\n.";

        fputs($sock, $msg . "\r\n");
        $resp = $r();

        $w("QUIT");
        $r();
        fclose($sock);

        $ok = substr(trim($resp), 0, 3) === '250';
        if (!$ok) error_log("[Mailer] Envío fallido: " . trim($resp));
        return $ok;
    }

    // ── Templates ────────────────────────────────────────

    public function welcomeStudent(string $email, string $name): bool {
        $safeName = htmlspecialchars($name, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
        $safeEmail = htmlspecialchars($email, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
        $html = $this->layout('¡Bienvenido a EduPro Química!', "
            <p>Hola <strong>{$safeName}</strong>,</p>
            <p>Tu cuenta ha sido creada exitosamente. Inicia sesión con el correo <strong>{$safeEmail}</strong> y la contraseña que elegiste al registrarte.</p>
            <div style='text-align:center;margin:28px 0'>
                <a href='" . BASE_URL . "/login.html'
                   style='background:#2563eb;color:#fff;padding:13px 30px;border-radius:50px;text-decoration:none;font-weight:700'>
                   Iniciar sesión
                </a>
            </div>
        ");
        return $this->send($email, $name, '¡Bienvenido a EduPro Química!', $html);
    }

    public function resetPassword(string $email, string $name, string $token): bool {
        $link = BASE_URL . '/reset-password.html?token=' . $token . '&email=' . urlencode($email);
        $safeName = htmlspecialchars($name, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
        $html = $this->layout('Recupera tu contraseña', "
            <p>Hola <strong>{$safeName}</strong>,</p>
            <p>Recibimos una solicitud para restablecer tu contraseña.</p>
            <div style='text-align:center;margin:28px 0'>
                <a href='{$link}'
                   style='background:#2563eb;color:#fff;padding:13px 30px;border-radius:50px;text-decoration:none;font-weight:700'>
                   Restablecer contraseña
                </a>
            </div>
            <p>Este enlace expira en <strong>1 hora</strong>. Si no solicitaste esto, ignora este correo.</p>
        ");
        return $this->send($email, $name, 'Recuperación de contraseña – EduPro Química', $html);
    }

    private function layout(string $heading, string $content): string {
        return '<!DOCTYPE html><html lang="es"><head><meta charset="UTF-8"></head><body style="margin:0;padding:0;background:#f1f5f9;font-family:Arial,sans-serif">
<table width="100%" cellpadding="0" cellspacing="0" style="padding:40px 0">
<tr><td align="center">
<table width="560" cellpadding="0" cellspacing="0" style="background:#fff;border-radius:16px;overflow:hidden;max-width:560px">
  <tr><td style="background:linear-gradient(135deg,#1e1b4b,#2563eb);padding:28px;text-align:center">
      <div style="font-size:2rem">⚗️</div>
      <h1 style="color:#fff;margin:8px 0 4px;font-size:1.3rem">EduPro Química</h1>
      <p style="color:rgba(255,255,255,.75);margin:0;font-size:.88rem">' . htmlspecialchars($heading) . '</p>
  </td></tr>
  <tr><td style="padding:32px 36px;color:#1e293b;font-size:.95rem;line-height:1.7">' . $content . '</td></tr>
  <tr><td style="background:#f8fafc;padding:18px 36px;text-align:center;border-top:1px solid #e2e8f0">
      <p style="color:#94a3b8;font-size:.78rem;margin:0">© 2026 EduPro Química · Todos los derechos reservados</p>
  </td></tr>
</table>
</td></tr></table>
</body></html>';
    }
}
