<?php
/**
 * Envia e-mails transacionais pela API HTTPS do Resend.
 * Compatível com os planos Railway que bloqueiam SMTP de saída.
 * Variáveis: RESEND_API_KEY, RESEND_FROM_EMAIL e opcionalmente RESEND_FROM_NAME.
 */
function enviarEmail(string $destino, string $nome, string $link): bool
{
    $environment = [];
    $environmentPath = dirname(__DIR__) . DIRECTORY_SEPARATOR . '.env';

    if (is_readable($environmentPath)) {
        $lines = file($environmentPath, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
        if ($lines === false) {
            error_log('Resend: não foi possível ler o arquivo .env.');
            return false;
        }
        foreach ($lines as $line) {
            $line = trim($line);
            if ($line === '' || $line[0] === '#' || !preg_match('/^(?:export\s+)?([A-Za-z_][A-Za-z0-9_]*)\s*=\s*(.*)$/', $line, $matches)) {
                continue;
            }
            $value = trim($matches[2]);
            if (strlen($value) >= 2 && ($value[0] === '"' || $value[0] === "'") && $value[strlen($value) - 1] === $value[0]) {
                $value = substr($value, 1, -1);
            } else {
                $value = preg_replace('/\s+#.*$/', '', $value);
            }
            $environment[$matches[1]] = $value;
        }
    }

    $setting = static function (string $key, string $default = '') use ($environment): string {
        $value = getenv($key);
        return ($value !== false && $value !== '') ? $value : ($environment[$key] ?? $default);
    };

    $apiKey = trim($setting('RESEND_API_KEY'));
    $fromEmail = trim($setting('RESEND_FROM_EMAIL', 'onboarding@resend.dev'));
    $fromName = trim($setting('RESEND_FROM_NAME', 'Sistema de Gerenciamento de Estoque Cat'));

    if ($apiKey === '') {
        error_log('Resend: configure RESEND_API_KEY nas variáveis do ambiente.');
        return false;
    }
    if (!filter_var($destino, FILTER_VALIDATE_EMAIL) || !filter_var($fromEmail, FILTER_VALIDATE_EMAIL)) {
        error_log('Resend: endereço de e-mail do remetente ou destinatário inválido.');
        return false;
    }

    $nomeSeguro = htmlspecialchars($nome, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    $linkSeguro = htmlspecialchars($link, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    $html = "
    <div style='max-width:600px;margin:auto;padding:30px;font-family:Arial,sans-serif;border:1px solid #ddd;border-radius:10px;'>
        <h2 style='color:#2563eb'>Sistema de Gerenciamento de Estoque Cat</h2>
        <p>Olá, <strong>{$nomeSeguro}</strong>.</p>
        <p>Recebemos uma solicitação para redefinir sua senha.</p>
        <p>Clique no botão abaixo:</p>
        <div style='text-align:center;'>
            <a href='{$linkSeguro}' style='background:#2563eb;color:white;padding:15px 25px;text-decoration:none;border-radius:8px;display:inline-block;font-weight:bold;'>Redefinir Senha</a>
        </div>
        <p>Este link é válido por apenas <strong>5 minutos</strong>.</p>
        <hr>
        <small>Se você não solicitou esta alteração, basta ignorar este e-mail.</small>
    </div>";

    $payload = [
        'from' => $fromName . ' <' . $fromEmail . '>',
        'to' => [$destino],
        'subject' => 'Recuperação de Senha',
        'html' => $html,
        'text' => "Olá, {$nome}. Recebemos uma solicitação para redefinir sua senha. Acesse o link para redefini-la: {$link}. Este link é válido por 5 minutos. Se você não solicitou esta alteração, ignore este e-mail."
    ];
    $json = json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    if ($json === false) {
        error_log('Resend: não foi possível preparar o conteúdo do e-mail.');
        return false;
    }

    $context = stream_context_create([
        'http' => [
            'method' => 'POST',
            'header' => "Authorization: Bearer {$apiKey}\r\nContent-Type: application/json\r\nAccept: application/json\r\n",
            'content' => $json,
            'timeout' => 20,
            'ignore_errors' => true
        ]
    ]);
    $response = @file_get_contents('https://api.resend.com/emails', false, $context);
    $statusCode = 0;
    foreach (($http_response_header ?? []) as $header) {
        if (preg_match('/^HTTP\/\S+\s+(\d{3})/', $header, $matches)) {
            $statusCode = (int) $matches[1];
        }
    }

    if ($response === false || $statusCode < 200 || $statusCode >= 300) {
        $apiError = '';
        if (is_string($response) && $response !== '') {
            $decoded = json_decode($response, true);
            if (is_array($decoded)) {
                $apiError = (string) ($decoded['message'] ?? $decoded['error'] ?? '');
            }
        }
        error_log('Resend: falha no envio. HTTP ' . $statusCode . ($apiError !== '' ? ' - ' . substr($apiError, 0, 300) : ''));
        return false;
    }
    return true;
}
