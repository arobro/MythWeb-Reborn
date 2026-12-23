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

// Slider ranges, all in whole steps from the lowest value
    $Playback = array(
        'width'    => array('setting' => 'WebFLV_w',  'min' => 160, 'max' => 1920, 'step' => 160, 'default' => 320, 'unit' => 'px'),
        'vbitrate' => array('setting' => 'WebFLV_vb', 'min' => 128, 'max' => 2560, 'step' => 128, 'default' => 256, 'unit' => 'kbps'),
        'abitrate' => array('setting' => 'WebFLV_ab', 'min' => 32,  'max' => 192,  'step' => 32,  'default' => 64,  'unit' => 'kbps'),
    );

// Save?
    if (!empty($_POST['save'])) {
        foreach ($Playback as $name => $range) {
            $value = $_POST[$name] ?? '';
            $value = is_string($value) ? (int)$value : 0;
            setting($range['setting'], null, $value > 0 ? min($range['max'], max($range['min'], $value)) : $range['default']);
        }
    }

// These settings are limited to MythWeb itself
    $Settings_Hosts = 'MythWeb';