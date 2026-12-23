<?php
/**
 * MythWeb Streaming/Downtnad Module - ASX Playlist Generator
 */

$serverToken = $_SESSION['user_token'];

// 1. Address of the stream, without the .asx extension.  Players can't log in, so it goes through /tn/ with a token.
$streamUri = preg_replace('/\.[a-z0-9]+$/i', '', strtok($_SERVER['REQUEST_URI'] ?? '', '?'));
$mediaUrl  = root_url.'tn/'.ltrim($streamUri, '/').'?token='.urlencode($serverToken);

// 2. Some players can't use https
if (setting('WebStreamHttp'))
    $mediaUrl = preg_replace('#^https://([^/:]+)(:\d+)?/#', 'http://$1/', $mediaUrl);

// 3. Escape for XML Output
$rawTitle    = !empty($title) ? html_entity_decode($title, ENT_QUOTES | ENT_QUOTES, 'UTF-8') : 'MythTV Stream';
$rawSubtitle = !empty($subtitle) ? html_entity_decode($subtitle, ENT_QUOTES | ENT_QUOTES, 'UTF-8') : '';

$titleStr    = htmlspecialchars($rawTitle, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
$subtitleStr = htmlspecialchars($rawSubtitle, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
$mediaUrlXml = htmlspecialchars($mediaUrl, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');

$entryTitle = $subtitleStr !== '' ? "$titleStr - $subtitleStr" : $titleStr;

// 4. Generate ASX XML Playlist
$asxContent = <<<EOF
<ASX version = "3.0">
<TITLE>$titleStr</TITLE>
<ENTRY>
<TITLE>$entryTitle</TITLE>
<AUTHOR>MythTV - MythWeb</AUTHOR>
<COPYRIGHT>GPL</COPYRIGHT>
<REF HREF = "$mediaUrlXml" />
</ENTRY>
</ASX>
EOF;

// 5. Output Headers and XML Content
$cleanTitle    = $rawTitle;
$cleanSubtitle = $rawSubtitle;
$downtnadFilename = str_replace(['"', "\r", "\n"], '', ($cleanSubtitle ? "$cleanTitle-$cleanSubtitle" : $cleanTitle) . '.asx');

header('Content-Type: video/x-ms-asf');
header('Content-Length: ' . strlen($asxContent));
header('Content-Disposition: attachment; filename="' . $downtnadFilename . '"');
header('Cache-Control: no-cache, must-revalidate');

echo $asxContent;
exit;