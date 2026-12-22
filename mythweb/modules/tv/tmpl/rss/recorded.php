<?php
/**
 * Create a rss of the recorded programs.
 *
 * @license     GPL
 *
 * @package     MythWeb
 * @subpackage  TV
 *
 **/

    $Feed = new FeedWriter(RSS2);
    $Feed->setTitle('MythWeb - '.t('Recorded Programs'));
    $Feed->setLink(root_url);
    $Feed->setDescription('MythWeb - '.t('Recorded Programs'));

    foreach ($All_Shows as $show) {
        $item = $Feed->createNewItem();

        $item->setTitle(htmlspecialchars($show->title.(strlen($show->subtitle ?? '') > 0 ? ' - '.$show->subtitle : ''), ENT_QUOTES | ENT_XML1, 'UTF-8'));
        $item->setLink(root_url.'tv/detail/'.$show->chanid.'/'.$show->recstartts);
        $item->setDate($show->starttime);
        $item->setDescription(htmlspecialchars((string)$show->description, ENT_QUOTES, 'UTF-8'));

        $Feed->addItem($item);
    }

    $Feed->generateFeed();