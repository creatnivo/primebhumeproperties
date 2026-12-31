<?php
// Shared-host enquiry endpoint: validates, filters spam, stores privately, then emails the team (Cc the visitor).
const MAIL_TO = 'rajeshkumarb1@gmail.com';
const SITE_DOMAIN = 'primebhumeproperties.com'; // fixed: never derive mail headers from the request Host
const MAIL_FROM = 'noreply@'.SITE_DOMAIN;
const PROJECTS = '__PROJECTS__';   // shared.cjs replaces this with the JSON list of listing names
const MIN_FILL_MS = 3000;          // humans take longer than this to fill the form
const PER_IP_10_MIN = 3;
const PER_IP_DAY = 10;
const ALL_DAY = 100;               // caps outgoing mail even if many IPs are used

header('X-Content-Type-Options: nosniff');
header('Cache-Control: no-store');

function finish(int $code): void { http_response_code($code); exit; }
function h(string $s): string { return htmlspecialchars($s, ENT_QUOTES | ENT_HTML5 | ENT_SUBSTITUTE, 'UTF-8'); }

if ($_SERVER['REQUEST_METHOD'] !== 'POST') { header('Allow: POST'); finish(405); }
if (stripos($_SERVER['CONTENT_TYPE'] ?? '', 'application/json') !== 0) finish(415);

// Same-site check: browsers send Origin on POST; scripts posting from elsewhere fail here.
$source = $_SERVER['HTTP_ORIGIN'] ?? $_SERVER['HTTP_REFERER'] ?? '';
$sourceHost = parse_url($source, PHP_URL_HOST);
$sourcePort = parse_url($source, PHP_URL_PORT);
$host = strtolower($_SERVER['HTTP_HOST'] ?? '');
if (!$sourceHost || strtolower($sourceHost.($sourcePort ? ':'.$sourcePort : '')) !== $host) finish(403);

$data = json_decode(file_get_contents('php://input', false, null, 0, 8192), true);
if (!is_array($data)) finish(400);

// Honeypot and timing: pretend success so bots learn nothing.
if (($data['website'] ?? '') !== '' || !is_numeric($data['elapsed'] ?? null) || $data['elapsed'] < MIN_FILL_MS) finish(201);

// Sanitize: UTF-8 only, no control characters (message keeps line breaks), no HTML tags, length caps.
$limits = ['name' => 100, 'email' => 254, 'phone' => 13, 'project' => 120, 'message' => 1000];
$entry = ['date' => gmdate('c')];
foreach ($limits as $key => $max) {
    $value = $data[$key] ?? '';
    if (!is_string($value) || !mb_check_encoding($value, 'UTF-8')) finish(400);
    $value = str_replace("\r", '', $value);
    $value = preg_replace($key === 'message' ? '/[^\P{C}\n]/u' : '/\p{C}/u', '', $value);
    $value = trim(preg_replace('/[ \t]+/u', ' ', strip_tags($value)));
    if (mb_strlen($value) > $max) finish(400);
    $entry[$key] = $value;
}
$entry['email'] = strtolower($entry['email']);
if (!preg_match('/^[\p{L}\p{M} .\'-]{2,100}$/u', $entry['name'])) finish(400);
if (!preg_match('/^([+]91)?[6-9][0-9]{9}$/D', $entry['phone'])) finish(400);
// ASCII-only, single address: blocks extra recipients and header tricks in the Cc line.
if (!preg_match('/^[a-z0-9._%+-]+@[a-z0-9-]+(\.[a-z0-9-]+)*\.[a-z]{2,}$/D', $entry['email'])
    || !filter_var($entry['email'], FILTER_VALIDATE_EMAIL)) finish(400);
$projects = json_decode(PROJECTS, true);
if (is_array($projects)) {
    if (!in_array($entry['project'], array_merge(['General enquiry'], $projects), true)) finish(400);
} elseif (!preg_match('/^[\p{L}\p{N} .,&()\'-]{2,120}$/u', $entry['project'])) finish(400);
if (preg_match('~https?://|www\.|\[url|<a\s~i', $entry['message'])) finish(422);

$root = realpath($_SERVER['DOCUMENT_ROOT'] ?? '');
if (!$root || dirname($root) === $root) finish(500);
$dir = dirname($root).'/.primebhume-private';
umask(0077);
if (!is_dir($dir) && !@mkdir($dir, 0700) && !is_dir($dir)) finish(500);

// Rate limit by hashed client address (REMOTE_ADDR only: forwarded headers can be forged).
$lock = @fopen($dir.'/ratelimit.json', 'c+');
if (!$lock || !flock($lock, LOCK_EX)) finish(500);
$now = time();
$hits = json_decode(stream_get_contents($lock), true) ?: [];
$hits = array_filter($hits, fn($t) => $t > $now - 86400);
$ip = hash('sha256', ($_SERVER['REMOTE_ADDR'] ?? '').'|'.SITE_DOMAIN);
$recent = 0; $mineAll = 0;
foreach ($hits as $k => $t) {
    if (!str_starts_with($k, $ip.'.')) continue;
    $mineAll++;
    if ($t > $now - 600) $recent++;
}
if ($recent >= PER_IP_10_MIN || $mineAll >= PER_IP_DAY || count($hits) >= ALL_DAY) {
    flock($lock, LOCK_UN);
    finish(429);
}
$hits[$ip.'.'.bin2hex(random_bytes(4))] = $now;
ftruncate($lock, 0);
rewind($lock);
fwrite($lock, json_encode($hits));
fflush($lock);
flock($lock, LOCK_UN);
fclose($lock);

// Email: every value is HTML-escaped in the HTML part; headers carry only validated or encoded text.
$when = (new DateTime('now', new DateTimeZone('Asia/Kolkata')))->format('d M Y, h:i A').' IST';
$message = $entry['message'] !== '' ? $entry['message'] : '—';
$rows = [
    'Name' => h($entry['name']),
    'Email' => '<a href="mailto:'.h($entry['email']).'" style="color:#104638">'.h($entry['email']).'</a>',
    'Phone' => '<a href="tel:'.h($entry['phone']).'" style="color:#104638">'.h($entry['phone']).'</a>',
    'Property' => h($entry['project']),
    'Received' => h($when),
];
$rowHtml = '';
foreach ($rows as $label => $value) {
    $rowHtml .= '<tr><td style="padding:10px 0;color:#66756e;font-size:13px;width:110px;vertical-align:top;border-bottom:1px solid #eef0ee">'.$label.'</td>'
        .'<td style="padding:10px 0;color:#143d34;font-size:15px;font-weight:600;border-bottom:1px solid #eef0ee">'.$value.'</td></tr>';
}
$html = '<!DOCTYPE html><html><head><meta charset="UTF-8"><meta name="viewport" content="width=device-width"></head>'
    .'<body style="margin:0;padding:0;background:#f4f1ea;font-family:Arial,Helvetica,sans-serif">'
    .'<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="background:#f4f1ea;padding:24px 12px"><tr><td align="center">'
    .'<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="max-width:560px;background:#ffffff;border-radius:12px;overflow:hidden">'
    .'<tr><td style="background:#103b32;padding:24px 28px;color:#efd099;font:bold 22px Georgia,serif">Prime Bhume Properties'
    .'<div style="color:#ffffff;font:13px Arial,sans-serif;opacity:.8;margin-top:4px">New website enquiry</div></td></tr>'
    .'<tr><td style="padding:28px">'
    .'<p style="margin:0 0 16px;color:#143d34;font-size:15px;line-height:1.6">Hi '.h($entry['name']).',<br>Thank you for contacting Prime Bhume Properties. We have received your enquiry and our team will get back to you shortly. Here is a copy of the details you shared:</p>'
    .'<table role="presentation" width="100%" cellpadding="0" cellspacing="0">'.$rowHtml.'</table>'
    .'<div style="margin-top:20px;color:#66756e;font-size:13px">Message</div>'
    .'<div style="margin-top:6px;padding:14px 16px;background:#f7f5ef;border-left:4px solid #b68a46;border-radius:6px;color:#143d34;font-size:15px;line-height:1.6">'.nl2br(h($message)).'</div>'
    .'</td></tr>'
    .'<tr><td style="padding:18px 28px;background:#f7f5ef;color:#66756e;font-size:12px;line-height:1.5">Sent from the enquiry form on '.SITE_DOMAIN.'. Reply to this email to respond to the customer.</td></tr>'
    .'</table></td></tr></table></body></html>';
$text = "Prime Bhume Properties – New website enquiry\n\n"
    ."Hi {$entry['name']},\nThank you for contacting Prime Bhume Properties. We have received your enquiry and our team will get back to you shortly.\n\n"
    ."Name: {$entry['name']}\nEmail: {$entry['email']}\nPhone: {$entry['phone']}\nProperty: {$entry['project']}\nReceived: $when\n\n"
    ."Message:\n$message\n\n-- \nSent from the enquiry form on ".SITE_DOMAIN."\n";

$boundary = 'pb-'.bin2hex(random_bytes(12));
$body = "--$boundary\r\nContent-Type: text/plain; charset=UTF-8\r\nContent-Transfer-Encoding: base64\r\n\r\n".chunk_split(base64_encode($text))
    ."--$boundary\r\nContent-Type: text/html; charset=UTF-8\r\nContent-Transfer-Encoding: base64\r\n\r\n".chunk_split(base64_encode($html))
    ."--$boundary--\r\n";
$encode = fn(string $s) => '=?UTF-8?B?'.base64_encode($s).'?=';
$headers = [
    'From' => $encode('Prime Bhume Properties').' <'.MAIL_FROM.'>',
    'Cc' => $entry['email'],
    'Reply-To' => $entry['email'],
    'MIME-Version' => '1.0',
    'Content-Type' => 'multipart/alternative; boundary="'.$boundary.'"',
    'X-Mailer' => 'primebhume-enquiry',
];
$subject = $encode('Enquiry: '.$entry['project'].' – '.$entry['name']);
$entry['mailed'] = @mail(MAIL_TO, $subject, $body, $headers, '-f'.MAIL_FROM);
if (!$entry['mailed']) error_log('primebhume enquiry: mail() failed');

$line = json_encode($entry, JSON_UNESCAPED_UNICODE)."\n";
$written = @file_put_contents($dir.'/enquiries.jsonl', $line, FILE_APPEND | LOCK_EX);
if ($written !== strlen($line)) finish(500);
finish($entry['mailed'] ? 201 : 202);
