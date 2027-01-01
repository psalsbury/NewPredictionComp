<?php
declare(strict_types=1);
// A league with only its owner in it (bots don't count) gets an invite prompt until a friend joins.
require_once __DIR__.'/league-share.php';
/** Ids of this player's own leagues with no other real person in them. */
function pcSoloLeagues(PDO $db,int $uid):array{
 if($uid<1)return [];
 $q=$db->prepare('SELECT l.id FROM leagues l WHERE l.owner_user_id=? AND NOT EXISTS(SELECT 1 FROM league_members m JOIN users u ON u.id=m.user_id WHERE m.league_id=l.id AND m.user_id<>l.owner_user_id AND COALESCE(u.is_bot,0)=0)');
 $q->execute([$uid]);return array_map('intval',$q->fetchAll(PDO::FETCH_COLUMN));
}
function pcSoloNudge(string $name,string $code):string{
 $e=fn($v)=>htmlspecialchars((string)$v,ENT_QUOTES,'UTF-8');
 return '<div class="solonudge"><p><b>You’re the only one in '.$e($name).'.</b> Send your mates the link: they can play straight away, no sign-up.</p><div><a class="sharebtn whatsapp" href="'.$e(pcLeagueWhatsAppUrl($name,$code)).'" target="_blank" rel="noopener">Invite on WhatsApp</a><button type="button" class="sharebtn" data-link="'.$e(pcLeagueInviteUrl($code)).'" onclick="copyText(this.dataset.link,this,\'✓ Copied\',\'Copy this invite link:\')">Copy invite link</button></div></div>';
}
