<?php
/**
 * Set the size and bitrates for video playback
 *
 * @license     GPL
 *
 * @package     MythWeb
 * @subpackage  Settings
 *
 **/

    function playback_slider($name, $label) {
        global $Playback;
        $range = $Playback[$name];
        $value = (int)_or(setting($range['setting']), $range['default'], true);
    // Show the same step that the slider will stop on
        $value = $range['min'] + $range['step'] * round((min($range['max'], max($range['min'], $value)) - $range['min']) / $range['step']);
        $label = html_entities($label);
        echo "<input type=\"range\" name=\"$name\" title=\"$label\" aria-label=\"$label\" style=\"width: min(20em, 28vw); vertical-align: middle\""
            ." min=\"{$range['min']}\" max=\"{$range['max']}\" step=\"{$range['step']}\" value=\"$value\""
            ." oninput=\"this.nextElementSibling.value = this.value + ' {$range['unit']}'\">"
            ." <output>$value {$range['unit']}</output>";
    }
?>

<form class="form" method="post" action="<?php echo form_action ?>">

<table border="0" cellspacing="0" cellpadding="0" style="min-width: 45em">
<tr>
    <th valign="top"><?php echo t('Width') ?>:</th>
    <td><?php playback_slider('width', t('Width')) ?>
         <br>
         <?php echo t('(height is calculated automatically from the recording aspect ratio)') ?>
         </td>
</tr><tr>
    <th><?php echo t('Video Bitrate') ?>:</th>
    <td><?php playback_slider('vbitrate', t('Video Bitrate')) ?></td>
</tr><tr>
    <th><?php echo t('Audio Bitrate') ?>:</th>
    <td><?php playback_slider('abitrate', t('Audio Bitrate')) ?></td>
</tr><tr>
    <td align="right"><input type="reset"  class="submit" value="<?php echo t('Reset') ?>"></td>
    <td align="center"><input type="submit" class="submit" name="save" value="<?php echo t('Save') ?>"></td>
</tr>
</table>

</form>