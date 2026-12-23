<?php
// Rude-word check for player and league names (Pete, 2026-11-22: "control rude words"). Names are shown publicly, so a name
// that contains a swear word, slur or sexual word is refused. It sees through common tricks: capitals, spaces or dots
// between letters (f.u.c.k), number swaps (sh1t, 4ss) and stretched letters (fuuuck).
// Lists are split so ordinary names aren't caught by accident (the "Scunthorpe problem"):
//  RUDE_ANY   caught anywhere, even inside a longer word or with the letters spread out.
//  RUDE_WORD  caught only as a whole word, because they hide inside ordinary words
//             (cock in Hancock, ass in Cassie, sex in Essex, cum in cucumber, tit in Titan, anus in Uranus).
//  RUDE_SAFE  ordinary words that contain a RUDE_ANY word; they are taken out before checking.
const RUDE_ANY = ['fuck', 'fuk', 'fck', 'fcuk', 'phuck', 'cunt', 'kunt', 'shit', 'nigger', 'nigga', 'niggr', 'faggot', 'fagot',
    'wank', 'twat', 'whore', 'slut', 'bitch', 'bastard', 'dickhead', 'cocksuck', 'motherf', 'bollock', 'rapist', 'paedo',
    'hitler', 'porn', 'penis', 'vagina', 'pussy', 'dildo', 'jizz', 'spunk', 'tosser', 'arsehole', 'asshole', 'piss',
    'retard', 'spastic', 'tranny', 'blowjob', 'handjob', 'boner', 'nonce', 'minge', 'bellend', 'bukkake', 'cumshot',
    'testicle', 'scrotum', 'butthole', 'kkk', 'gestapo'];
const RUDE_WORD = ['ass', 'arse', 'asses', 'arses', 'tit', 'tits', 'titty', 'titties', 'boob', 'boobs', 'cock', 'cocks', 'dick',
    'dicks', 'prick', 'pricks', 'crap', 'sex', 'sexy', 'cum', 'clit', 'fag', 'fags', 'rape', 'raped', 'pedo', 'nazi', 'nazis',
    'coon', 'paki', 'chink', 'kike', 'wog', 'spaz', 'poof', 'homo', 'slag', 'slags', 'hoe', 'hoes', 'nob', 'nobhead', 'knob',
    'knobhead', 'shag', 'shagger', 'horny', 'anus', 'heil', 'bumhole', 'shite', 'feck', 'bugger', 'puta', 'merde', 'scheisse'];
const RUDE_SAFE = ['scunthorpe', 'penistone', 'therapist', 'shiitake', 'shitake', 'snigger', 'cockburn', 'pissarro'];
// Stretched letters: these roots are still safe once doubled letters are squashed (fuuuck, jizzz). Not all are:
// squashing nigger gives niger, which would catch Niger and Nigel's friends.
const RUDE_SQUASH = ['fuck', 'faggot', 'asshole', 'bollock', 'jizz', 'shit', 'cunt', 'twat', 'wank', 'slut', 'bitch', 'porn'];

function rude_fold(string $s): string { // lower case, number/symbol swaps, letters only
    $s = strtolower($s);
    $s = strtr($s, ['0' => 'o', '1' => 'i', '!' => 'i', '|' => 'i', '3' => 'e', '4' => 'a', '@' => 'a', '5' => 's', '$' => 's', '7' => 't', '8' => 'b', '9' => 'g', '+' => 't']);
    return preg_replace('/[^a-z]/', '', $s) ?? '';
}
function rude_squash(string $s): string { return preg_replace('/(.)\1+/', '$1', $s) ?? $s; } // fuuuck -> fuck

function rude_name(string $name): bool {
    if ($name === '') return false;
    // Anywhere: the whole name run together (f.u.c.k -> fuck), with known safe words taken out first
    $flat = str_replace(RUDE_SAFE, '', rude_fold($name));
    foreach (RUDE_ANY as $w) if (strpos($flat, $w) !== false) return true;
    $sq = rude_squash($flat);
    foreach (RUDE_SQUASH as $w) if (strpos($sq, rude_squash($w)) !== false) return true;
    // Whole words: split at spaces, punctuation and camelCase (BigDick -> big dick)
    $spaced = preg_replace('/(?<=[a-z])(?=[A-Z])/', ' ', $name) ?? $name;
    foreach (preg_split('/[\s._\'-]+/u', $spaced) ?: [] as $w) {
        $w = rude_fold($w);
        if ($w !== '' && (in_array($w, RUDE_WORD, true) || in_array(rude_squash($w), RUDE_WORD, true))) return true;
    }
    // Letters typed with gaps ("a s s"): runs of single letters joined back into one word
    if (preg_match_all('/(?:^|\s)(\S)(?=\s|$)/u', $name, $m) && count($m[1]) >= 3) {
        $j = rude_fold(implode('', $m[1]));
        if (in_array($j, RUDE_WORD, true) || in_array(rude_squash($j), RUDE_WORD, true)) return true;
    }
    return false;
}
