<?php
/**
 * Music player
 *
 * @license     GPL
 *
 * @package     MythWeb
 * @subpackage  Music
 *
 **/

// Set the desired page title
    $page_title = 'MythWeb - '.t('Music');

// Custom headers
    $headers[] = '<link rel="stylesheet" type="text/css" href="'.root_url.'skins/music.css">';

// Strings used by the player script
    $music_strings = array(
        '#'                                             => t('#'),
        'Add to Queue'                                  => t('Add to Queue'),
        'Album'                                         => t('Album'),
        'Albums'                                        => t('Albums'),
        'All songs'                                     => t('All songs'),
        'Any'                                           => t('Any'),
        'Artist'                                        => t('Artist'),
        'Artists'                                       => t('Artists'),
        'Cancel'                                        => t('Cancel'),
        'Could not load the music library.'             => t('Could not load the music library.'),
        'Could not play this song.'                     => t('Could not play this song.'),
        'Could not save the playlist.'                  => t('Could not save the playlist.'),
        'Create Mix'                                    => t('Create Mix'),
        'Delete'                                        => t('Delete'),
        'Delete the playlist "$1"?'                     => t('Delete the playlist "$1"?'),
        'From albums'                                   => t('From albums'),
        'From artists'                                  => t('From artists'),
        'From genres'                                   => t('From genres'),
        'Genre'                                         => t('Genre'),
        'Genres'                                        => t('Genres'),
        'Go to Album'                                   => t('Go to Album'),
        'Go to Artist'                                  => t('Go to Artist'),
        'Minimum rating'                                => t('Minimum rating'),
        'Most Played Albums'                            => t('Most Played Albums'),
        'Most Played Artists'                           => t('Most Played Artists'),
        'Most Played Songs'                             => t('Most Played Songs'),
        'New Playlist'                                  => t('New Playlist'),
        'No songs match your search'                    => t('No songs match your search'),
        'Number of songs'                               => t('Number of songs'),
        'OK'                                            => t('OK'),
        'Pause'                                         => t('Pause'),
        'Play'                                          => t('Play'),
        'Play All'                                      => t('Play All'),
        'Play Next'                                     => t('Play Next'),
        'Playlist name'                                 => t('Playlist name'),
        'Playlists'                                     => t('Playlists'),
        'Random Mix'                                    => t('Random Mix'),
        'Rating'                                        => t('Rating'),
        'Recently Added Albums'                         => t('Recently Added Albums'),
        'Recently Played'                               => t('Recently Played'),
        'Remove'                                        => t('Remove'),
        'Rename'                                        => t('Rename'),
        'Repeat off'                                    => t('Repeat off'),
        'Repeat queue'                                  => t('Repeat queue'),
        'Repeat song'                                   => t('Repeat song'),
        'Select some items above, or choose All songs.' => t('Select some items above, or choose All songs.'),
        'Songs'                                         => t('Songs'),
        'Stats'                                         => t('Stats'),
        'This playlist is empty'                        => t('This playlist is empty'),
        'Time'                                          => t('Time'),
        'Title'                                         => t('Title'),
        'Top Rated Songs'                               => t('Top Rated Songs'),
        'Unknown Album'                                 => t('Unknown Album'),
        'Unknown Artist'                                => t('Unknown Artist'),
        'Various Artists'                               => t('Various Artists'),
        'Year'                                          => t('Year')
    );

    $music_config = array('root'    => root_url,
                          'api'     => root_url.'music/api',
                          'stream'  => root_url.'music/stream',
                          'token'   => $_SESSION['csrf_token'] ?? '',
                          'strings' => $music_strings);

// Print the page header
    require 'modules/_shared/tmpl/'.tmpl.'/header.php';
?>

<div id="music_player" class="music-player">

    <nav class="music-sidebar" aria-label="<?php echo html_entities(t('Music')) ?>">
        <h3 class="menu"><?php echo t('Library') ?></h3>
        <ul>
            <li><a href="music#songs" data-view="songs"><span class="music-icon" data-icon="songs"></span><?php echo t('Songs') ?></a></li>
            <li><a href="music#artists" data-view="artists"><span class="music-icon" data-icon="artist"></span><?php echo t('Artists') ?></a></li>
            <li><a href="music#albums" data-view="albums"><span class="music-icon" data-icon="album"></span><?php echo t('Albums') ?></a></li>
            <li><a href="music#genres" data-view="genres"><span class="music-icon" data-icon="genre"></span><?php echo t('Genres') ?></a></li>
        </ul>
        <ul>
            <li><a href="music#playlists" data-view="playlists"><span class="music-icon" data-icon="playlist"></span><?php echo t('Playlists') ?></a></li>
            <li><a href="music#random" data-view="random"><span class="music-icon" data-icon="shuffle"></span><?php echo t('Random Mix') ?></a></li>
            <li><a href="music#stats" data-view="stats"><span class="music-icon" data-icon="stats"></span><?php echo t('Stats') ?></a></li>
        </ul>
    </nav>

    <main class="music-main">
        <div class="music-toolbar menu">
            <div class="music-heading">
                <h2 id="music_title"><?php echo t('Music') ?></h2>
            </div>
            <div class="music-actions commands" id="music_actions"></div>
            <input type="search" id="music_search" placeholder="<?php echo html_entities(t('Search')) ?>" aria-label="<?php echo html_entities(t('Search')) ?>">
        </div>
        <div class="music-content" id="music_content">
            <p class="music-message"><?php echo t('Loading library...') ?></p>
        </div>
    </main>

    <aside class="music-queue" aria-label="<?php echo html_entities(t('Play Queue')) ?>">
        <h3 class="menu"><span><?php echo t('Play Queue') ?> <span class="music-count" id="music_queue_count"></span></span>
            <span class="music-queue-buttons">
                <button type="button" class="music-icon-button" id="music_queue_save" title="<?php echo html_entities(t('Save as Playlist')) ?>"><span class="music-icon" data-icon="playlist"></span></button>
                <button type="button" class="music-icon-button" id="music_queue_clear" title="<?php echo html_entities(t('Clear Queue')) ?>"><span class="music-icon" data-icon="clear"></span></button>
            </span>
        </h3>
        <ol class="music-queue-list" id="music_queue"></ol>
        <p class="music-message" id="music_queue_empty"><?php echo t('The play queue is empty') ?></p>
    </aside>

    <footer class="music-nowplaying menu menu_border_t">
        <div class="music-transport">
            <div class="music-buttons">
                <button type="button" class="music-icon-button" id="music_prev" title="<?php echo html_entities(t('Previous')) ?>"><span class="music-icon" data-icon="prev"></span></button>
                <button type="button" class="music-icon-button music-play" id="music_play" title="<?php echo html_entities(t('Play')) ?>"><span class="music-icon" data-icon="play"></span></button>
                <button type="button" class="music-icon-button" id="music_next" title="<?php echo html_entities(t('Next')) ?>"><span class="music-icon" data-icon="next"></span></button>
                <button type="button" class="music-icon-button" id="music_repeat" title="<?php echo html_entities(t('Repeat off')) ?>" aria-pressed="false"><span class="music-icon" data-icon="repeat"></span></button>
            </div>
            <div class="music-seek">
                <span id="music_time">0:00</span>
                <input type="range" id="music_seek" min="0" max="1000" value="0" step="1" aria-label="<?php echo html_entities(t('Time')) ?>">
                <span id="music_duration">0:00</span>
            </div>
        </div>
    </footer>

    <ul class="music-menu" id="music_menu" hidden></ul>
    <div class="music-toast" id="music_toast" hidden></div>
    <audio id="music_audio" preload="none"></audio>
</div>

<script type="application/json" id="music_config"><?php
    echo json_encode($music_config, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_AMP);
?></script>
<script type="text/javascript" src="<?php echo root_url ?>js/music.js"></script>

<?php
// Print the page footer
    require 'modules/_shared/tmpl/'.tmpl.'/footer.php';
