<?php
/**
 * Error page that needs nothing else loaded, so it also works while MythWeb is starting up
 *
 * @license     GPL
 *
 * @package     MythWeb
 *
 **/

    if (!headers_sent()) {
        http_response_code($status);
        header('Content-Type: text/html; charset=UTF-8');
    }
?>
<!DOCTYPE html>
<html>
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>MythWeb - <?php echo htmlspecialchars($header, ENT_QUOTES, 'UTF-8') ?></title>
    <style>
        body { background-color: #101a29; color: #ffffff; font-family: sans-serif; text-align: center; margin: 50px 10px; }
        .card { background-color: #335555; border: 1px solid #9090b0; display: inline-block; padding: 20px; text-align: left; max-width: 600px; overflow-wrap: anywhere; }
        h2 { background-color: #265990; border: 1px solid #9090b0; padding: 10px; margin: 0 0 15px 0; font-size: 24px; color: #ff5555; text-align: center; }
    </style>
</head>
<body>
<div class="card">
<h2><?php echo htmlspecialchars($header, ENT_QUOTES, 'UTF-8') ?></h2>
<?php echo nl2br(htmlspecialchars($text, ENT_QUOTES, 'UTF-8')) ?>

</div>
</body>
</html>
