<?php
/**
 * Show the security checklist
 *
 * @license     GPL
 *
 * @package     MythWeb
 * @subpackage  Security
 *
 **/

    $labels = array('good'  => array('Good',  '#2e7d32'),
                    'check' => array('Check', '#a65b00'),
                    'fix'   => array('Fix',   '#c62828'));
    $count  = array_count_values(array_column($Checks, 'status'));
?>

<table border="0" cellspacing="0" cellpadding="6" style="min-width: 45em; max-width: 70em">
<tr class="x-sep">
    <td colspan="3"><b>Good: <?php echo $count['good'] ?? 0 ?>, Check: <?php echo $count['check'] ?? 0 ?>, Fix: <?php echo $count['fix'] ?? 0 ?></b></td>
</tr>
<?php foreach ($Checks as $check) { ?>
<tr class="x-sep">
    <td align="center"><span style="display: inline-block; min-width: 4em; padding: 2px 6px; border-radius: 4px; color: #fff; background-color: <?php
        echo $labels[$check['status']][1] ?>"><?php echo $labels[$check['status']][0] ?></span></td>
    <th scope="row"><?php echo $check['name'] ?></th>
    <td><?php echo $check['details'] ?></td>
</tr>
<?php } ?>
</table>
