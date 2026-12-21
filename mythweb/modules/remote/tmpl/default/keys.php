<?php
/**
 * List of keystrokes to send to a frontend
 *
 * @license     GPL
 *
 * @package     MythWeb
 * @subpackage  Remote
 **/

// array(label, key, shifted label, shifted key, relative width, id)
    $kb_rows = array(
        array(array(t('Escape'), 'escape', null, null, 1.5),
              array('F1','f1','F13','f13'), array('F2','f2','F14','f14'), array('F3','f3','F15','f15'),
              array('F4','f4','F16','f16'), array('F5','f5','F17','f17'), array('F6','f6','F18','f18'),
              array('F7','f7','F19','f19'), array('F8','f8','F20','f20'), array('F9','f9','F21','f21'),
              array('F10','f10','F22','f22'), array('F11','f11','F23','f23'), array('F12','f12','F24','f24')),
        array(array('`','`','~','~'), array('1','1','!','!'), array('2','2','@','@'), array('3','3','#','#'),
              array('4','4','$','$'), array('5','5','%','%'), array('6','6','^','^'), array('7','7','&','&'),
              array('8','8','*','*'), array('9','9','(','('), array('0','0',')',')'), array('–','-','_','_'),
              array('=','=','+','+'), array(t('Backspace'), 'backspace', null, null, 2)),
        array(array(t('Tab'), 'tab', t('Back Tab'), 'backtab', 1.5),
              array('q','q','Q','Q'), array('w','w','W','W'), array('e','e','E','E'), array('r','r','R','R'),
              array('t','t','T','T'), array('y','y','Y','Y'), array('u','u','U','U'), array('i','i','I','I'),
              array('o','o','O','O'), array('p','p','P','P'), array('[','[','{','{'), array(']',']','}','}'),
              array('\\','\\','|','|', 1.5)),
        array(array(t('Caps Lock'), null, null, null, 1.75, 'capslock'),
              array('a','a','A','A'), array('s','s','S','S'), array('d','d','D','D'), array('f','f','F','F'),
              array('g','g','G','G'), array('h','h','H','H'), array('j','j','J','J'), array('k','k','K','K'),
              array('l','l','L','L'), array(';',';',':',':'), array("'","'",'"','"'),
              array(t('Enter'), 'enter', null, null, 2.25)),
        array(array(t('Shift'), null, null, null, 2.25, 'leftshift'),
              array('z','z','Z','Z'), array('x','x','X','X'), array('c','c','C','C'), array('v','v','V','V'),
              array('b','b','B','B'), array('n','n','N','N'), array('m','m','M','M'), array(',',',','<','<'),
              array('.','.','>','>'), array('/','/','?','?'),
              array(t('Shift'), null, null, null, 2.75, 'rightshift')),
        array(array(t('Space'), 'space', null, null, 8)),
    );

    $nav_rows = array(
        array(array(t('Insert'), 'insert'),  array(t('Home'), 'home'), array(t('Page Up'), 'pageup')),
        array(array(t('DeleteKey'), 'delete'), array(t('End'), 'end'), array(t('Page Down'), 'pagedown')),
        array(null, array(t('Up'), 'up'), null),
        array(array(t('Left'), 'left'), array(t('Down'), 'down'), array(t('Right'), 'right')),
    );

    function remote_key_button($k) {
        if ($k === null)
            return '<span class="rk-key rk-spacer" aria-hidden="true"></span>';
        $label  = $k[0];
        $key    = $k[1] ?? null;
        $slabel = $k[2] ?? null;
        $skey   = $k[3] ?? null;
        $width  = $k[4] ?? 1;
        $id     = $k[5] ?? null;
        $out = '<button type="button" class="rk-key'.($id ? ' rk-mod' : '').'"';
        if ($id)
            $out .= ' id="'.html_entities($id).'"';
        if ($key !== null)
            $out .= ' data-key="'.html_entities($key).'"';
        if ($skey !== null)
            $out .= ' data-shift-key="'.html_entities($skey).'" data-shift-label="'.html_entities($slabel).'"';
        $out .= ' data-label="'.html_entities($label).'"';
        $out .= ' style="flex-grow: '.(float)$width.'">'.html_entities($label).'</button>';
        return $out;
    }
?>

<div id="remote_keys">

    <div class="rk-toolbar">
        <button type="button" class="rk-key rk-mod" id="keypress"><?php echo t('Toggle Interactive Mode') ?></button>
        <input type="text" id="rk_type" class="rk-type" autocomplete="off" autocapitalize="off" autocorrect="off"
               spellcheck="false" aria-label="<?php echo html_entities(t('Toggle Interactive Mode')) ?>">
    </div>

    <div class="rk-board">
        <div class="rk-main">
<?php
    foreach ($kb_rows as $row) {
        echo '            <div class="rk-row">';
        foreach ($row as $k)
            echo remote_key_button($k);
        echo "</div>\n";
    }
?>
        </div>
        <div class="rk-nav">
<?php
    foreach ($nav_rows as $row) {
        echo '            <div class="rk-row">';
        foreach ($row as $k)
            echo remote_key_button($k);
        echo "</div>\n";
    }
?>
        </div>
    </div>

</div>

<script type="text/javascript">
<!--
(function() {
    var shift = false, capslock = false, busy = 0;
    var root  = document.getElementById('remote_keys');

    function shifted() { return shift || capslock; }

    function repaint() {
        root.querySelectorAll('button[data-shift-key]').forEach(function(b) {
            b.textContent = shifted() ? b.getAttribute('data-shift-label') : b.getAttribute('data-label');
        });
        ['leftshift', 'rightshift'].forEach(function(id) {
            document.getElementById(id).classList.toggle('pressed', shifted());
        });
        document.getElementById('capslock').classList.toggle('pressed', capslock);
    }

    function send_key(key) {
        if (navigator.vibrate) navigator.vibrate(10);
        MythRemote.post('remote/keys', { command: key }).then(function(text) {
            var first = text.split("\n")[0];
            if (first.indexOf('err:') === 0)
                alert(first.substr(4));
        });
    // Reset "shift" to off
        if (shift) {
            shift = false;
            repaint();
        }
    }

    root.addEventListener('click', function(e) {
        var b = e.target.closest('button.rk-key');
        if (!b || !root.contains(b)) return;
        switch (b.id) {
            case 'leftshift':
            case 'rightshift':
                if (!capslock) shift = !shift;
                repaint();
                return;
            case 'capslock':
                capslock = !capslock;
                shift = false;
                repaint();
                return;
            case 'keypress':
                toggle_keypress();
                return;
        }
        var key = shifted() && b.hasAttribute('data-shift-key')
                ? b.getAttribute('data-shift-key')
                : b.getAttribute('data-key');
        if (key) send_key(key);
    });

// Interactive mode: forward typed keys to the frontend
    var named = { Backspace: 'backspace', Tab: 'tab', Enter: 'enter', Escape: 'escape',
                  ArrowLeft: 'left', ArrowUp: 'up', ArrowRight: 'right', ArrowDown: 'down',
                  Delete: 'delete', Home: 'home', End: 'end', PageUp: 'pageup', PageDown: 'pagedown',
                  Insert: 'insert', ' ': 'space' };
    for (var n = 1; n <= 24; n++) named['F' + n] = 'f' + n;

    var input = document.getElementById('rk_type');
    var keypress = false;

    function handle_keydown(e) {
        if (e.ctrlKey || e.altKey || e.metaKey) return;
        if (named[e.key]) {
            send_key(named[e.key]);
            e.preventDefault();
        }
        else if (e.key && e.key.length === 1 && e.key !== 'Unidentified') {
            send_key(e.key);
            e.preventDefault();
        }
    }
// Mobile keyboards may not report keys on keydown
    input.addEventListener('input', function() {
        var v = input.value;
        input.value = '';
        for (var i = 0; i < v.length; i++)
            send_key(v[i] === ' ' ? 'space' : v[i]);
    });

    function toggle_keypress() {
        keypress = !keypress;
        document.getElementById('keypress').classList.toggle('pressed', keypress);
        input.classList.toggle('active', keypress);
        if (keypress) {
            input.addEventListener('keydown', handle_keydown);
            input.focus();
        }
        else {
            input.removeEventListener('keydown', handle_keydown);
            input.blur();
        }
    }

    repaint();
})();
// -->
</script>
