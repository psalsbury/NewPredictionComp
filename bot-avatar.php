<?php
declare(strict_types=1); require_once __DIR__.'/inc/bot-face.php'; require_once __DIR__.'/inc/config.php';
$id=max(0,(int)($_GET['id']??0));
$db=new PDO('sqlite:'.pc_db_path());
$q=$db->prepare('SELECT display_name,COALESCE(bot_grade,5) grade FROM users WHERE id=? AND is_bot=1');
$q->execute([$id]);$bot=$q->fetch(PDO::FETCH_ASSOC);
if(!$bot){http_response_code(404);exit;}
header('Content-Type: image/svg+xml; charset=UTF-8');
header('Cache-Control: public, max-age=86400');
echo pcBotFace($id,(string)$bot['display_name'],(int)$bot['grade']);
