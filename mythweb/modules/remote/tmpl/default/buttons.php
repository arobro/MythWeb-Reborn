<?php
/**
 * Basic remote control layout.  Buttons send MythTV's default key bindings.
 *
 * @license     GPL
 *
 * @package     MythWeb
 * @subpackage  Remote
 **/

// Button icons
    $rb_icons = array(
        'menu'    => '<path d="M3 6h18M3 12h18M3 18h18" stroke-width="2.6" stroke-linecap="round"/>',
        'mute'    => '<path d="M3 9h4l5-4v14l-5-4H3z" class="f"/><path d="M16 9l5 6M21 9l-5 6" stroke-width="2.4" stroke-linecap="round"/>',
        'info'    => '<circle cx="12" cy="5" r="2.2" class="f"/><path d="M9 10h4v9h2M9 19h6" stroke-width="2.6" stroke-linecap="round" stroke-linejoin="round"/>',
        'up'      => '<path d="M6 15l6-6 6 6" stroke-width="3" stroke-linecap="round" stroke-linejoin="round"/>',
        'down'    => '<path d="M6 9l6 6 6-6" stroke-width="3" stroke-linecap="round" stroke-linejoin="round"/>',
        'left'    => '<path d="M15 6l-6 6 6 6" stroke-width="3" stroke-linecap="round" stroke-linejoin="round"/>',
        'right'   => '<path d="M9 6l6 6-6 6" stroke-width="3" stroke-linecap="round" stroke-linejoin="round"/>',
        'ok'      => '<path d="M4 12.5l5 5L20 6.5" stroke-width="3.4" stroke-linecap="round" stroke-linejoin="round"/>',
        'back'    => '<path d="M8 5h13v14H8l-6-7z" class="f"/><path d="M11 9l6 6M17 9l-6 6" stroke-width="2.2" stroke-linecap="round" class="cut"/>',
        'rewind'  => '<path d="M12 6l-6 6 6 6M19 6l-6 6 6 6" stroke-width="3" stroke-linecap="round" stroke-linejoin="round"/>',
        'pause'   => '<rect x="5" y="4" width="5" height="16" rx="1" class="f"/><rect x="14" y="4" width="5" height="16" rx="1" class="f"/>',
        'ffwd'    => '<path d="M5 6l6 6-6 6M12 6l6 6-6 6" stroke-width="3" stroke-linecap="round" stroke-linejoin="round"/>',
        'prev'    => '<rect x="4" y="4" width="3.5" height="16" rx="1" class="f"/><path d="M20 4v16L8 12z" class="f"/>',
        'play'    => '<path d="M6 3.5v17L21 12z" class="f"/>',
        'next'    => '<rect x="16.5" y="4" width="3.5" height="16" rx="1" class="f"/><path d="M4 4v16l12-8z" class="f"/>',
    );

// Three cells per row; null is an empty cell.
// array(label or @icon, key, title, repeat while held)
    $rb_layout = array(
        array('1','1'), array('2','2'), array('3','3'),
        array('4','4'), array('5','5'), array('6','6'),
        array('7','7'), array('8','8'), array('9','9'),
        null,           array('0','0'), null,
        'gap',
        array('@menu', 'm',        t('Menu')),
        array('@mute', '\\',       t('Mute')),
        array('@info', 'i',        t('Info')),
        'gap',
        null,                         array('@up',   'up',    t('Up'),    true), null,
        array('@left', 'left', t('Left'), true), array('@ok', 'enter', t('OK')), array('@right', 'right', t('Right'), true),
        array('@back', 'escape', t('Back')),     array('@down', 'down', t('Down'), true), null,
        'gap',
        array('@rewind', '<',        t('Rewind'),       true),
        array('@pause',  'p',        t('Pause')),
        array('@ffwd',   '>',        t('Fast forward'), true),
        array('@prev',   'pageup',   t('Jump back'),    true),
        array('@play',   'p',        t('Play')),
        array('@next',   'pagedown', t('Jump forward'), true),
    );
?>

<div id="remote_buttons">
<?php
    foreach ($rb_layout as $cell) {
        if ($cell === 'gap') {
            echo '    <div class="rb-gap" aria-hidden="true"></div>', "\n";
            continue;
        }
        if ($cell === null) {
            echo '    <span class="rb-spacer" aria-hidden="true"></span>', "\n";
            continue;
        }
        $label  = $cell[0];
        $key    = $cell[1];
        $title  = $cell[2] ?? $label;
        $repeat = !empty($cell[3]);
        if ($label[0] === '@')
            $label = '<svg viewBox="0 0 24 24" aria-hidden="true">'.$rb_icons[substr($label, 1)].'</svg>';
        else
            $label = html_entities($label);
        echo '    <button type="button" class="rb-btn" data-key="', html_entities($key), '"',
             $repeat ? ' data-repeat="1"' : '',
             ' title="', html_entities($title), '" aria-label="', html_entities($title), '">',
             $label, "</button>\n";
    }
?>
</div>

<script type="text/javascript">
<!--
(function() {
    var root = document.getElementById('remote_buttons');
    var timer = null, repeater = null, fired = false;

    function stop() {
        clearTimeout(timer);
        clearInterval(repeater);
        timer = repeater = null;
    }

// Send on press; repeat while held for data-repeat buttons
    root.addEventListener('pointerdown', function(e) {
        var b = e.target.closest('button.rb-btn');
        if (!b) return;
        e.preventDefault();
        stop();
        fired = true;
        var key = b.getAttribute('data-key');
        MythRemote.sendKey(key);
        if (b.hasAttribute('data-repeat')) {
            timer = setTimeout(function() {
                repeater = setInterval(function() { MythRemote.sendKey(key); }, 180);
            }, 450);
        }
    });
    ['pointerup', 'pointercancel', 'pointerleave'].forEach(function(ev) {
        root.addEventListener(ev, stop);
    });

// Keyboard activation
    root.addEventListener('click', function(e) {
        var b = e.target.closest('button.rb-btn');
        if (!b) return;
        if (fired) { fired = false; return; }
        MythRemote.sendKey(b.getAttribute('data-key'));
    });

    root.addEventListener('contextmenu', function(e) {
        if (e.target.closest('button.rb-btn')) e.preventDefault();
    });
})();
// -->
</script>
