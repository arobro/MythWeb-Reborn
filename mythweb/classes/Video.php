<?php
/**
 * A MythVideo entry
 *
 * @license     GPL
 *
 * @package     MythWeb
 * @subpackage  Video
 **/

class Video {

    public $intid;
    public $plot;
    public $category;
    public $rating;
    public $title;
    public $subtitle;
    public $season;
    public $episode;
    public $director;
    public $inetref;
    public $year;
    public $userrating;
    public $length;
    public $showlevel;
    public $filename;
    public $cover_file;
    public $coverfile_db;           // cover name as stored in the database
    public $cover_url = '';
    public $cover_scaled_width;
    public $cover_scaled_height;
    public $childid;
    public $url;
    public $browse;
    public $genres = array();

/**
 * Load one video by id.
 *
 * @param int        $intid   video id
 * @param array|null $row     videometadata row, if already loaded
 * @param array|null $genres  genre ids, if already loaded
 **/
    public function __construct($intid, ?array $row = null, ?array $genres = null) {
        global $db;

        $this->intid = (int)$intid;
        if ($row === null)
            $row = $db->query_assoc('SELECT * FROM videometadata WHERE intid = ?', $this->intid) ?: array();

        $this->plot         = $row['plot'] ?? null;
        $this->category     = $row['category'] ?? null;
        $this->rating       = $row['rating'] ?? null;
        $this->title        = $row['title'] ?? null;
        $this->subtitle     = $row['subtitle'] ?? null;
        $this->season       = $row['season'] ?? null;
        $this->episode      = $row['episode'] ?? null;
        $this->director     = $row['director'] ?? null;
        $this->inetref      = $row['inetref'] ?? null;
        $this->year         = !empty($row['year']) ? $row['year'] : t('Unknown');
        $this->userrating   = !empty($row['userrating']) ? $row['userrating'] : t('Unknown');
        $this->length       = $row['length'] ?? null;
        $this->showlevel    = $row['showlevel'] ?? null;
        $this->filename     = $row['filename'] ?? null;
        $this->cover_file   = $row['coverfile'] ?? null;
        $this->coverfile_db = $row['coverfile'] ?? null;
        $this->browse       = $row['browse'] ?? null;
        $this->childid      = $row['childid'] ?? null;
        $this->url          = 'video/stream?Id='.$this->intid;

        $this->cover_scaled_width  = video_img_width;
        $this->cover_scaled_height = video_img_height;
        $this->find_cover();

        if ($genres === null) {
            $genres = array();
            $sh = $db->query('SELECT idgenre FROM videometadatagenre WHERE idvideo = ?', $this->intid);
            while ($id = $sh->fetch_col())
                $genres[] = (int)$id;
            $sh->finish();
        }
        $this->genres = $genres;
    }

/**
 * Load many videos with a few queries instead of three per video.
 *
 * @param string $where  SQL condition (already escaped), or ''
 * @return Video[]
 **/
    public static function load_list($where = '') {
        global $db;
        $rows = array();
        $sh = $db->query('SELECT * FROM videometadata '.($where ? "WHERE $where " : '').'ORDER BY title, season, episode');
        while ($row = $sh->fetch_assoc())
            $rows[(int)$row['intid']] = $row;
        $sh->finish();
        if (!$rows)
            return array();

        $genres = array_fill_keys(array_keys($rows), array());
        $sh = $db->query('SELECT idvideo, idgenre FROM videometadatagenre WHERE idvideo IN ('.implode(',', array_keys($rows)).')');
        while ($row = $sh->fetch_assoc())
            $genres[(int)$row['idvideo']][] = (int)$row['idgenre'];
        $sh->finish();

        $list = array();
        foreach ($rows as $intid => $row)
            $list[] = new Video($intid, $row, $genres[$intid]);
        return $list;
    }

/**
 * Coverart storage group folders (looked up once per request)
 **/
    private static function cover_dirs() {
        global $db;
        static $dirs = null;
        if ($dirs === null)
            $dirs = $db->query_list('SELECT dirname FROM storagegroup WHERE groupname = "Coverart"') ?: array();
        return $dirs;
    }

/**
 * Find the cover image and its scaled size
 **/
    private function find_cover() {
        if (!$this->cover_file || $this->cover_file == 'No Cover')
            return;
    // Look for the stored name, then its bare file name (older entries stored a full path)
        foreach (array_unique(array($this->cover_file, basename($this->cover_file))) as $name) {
            foreach (self::cover_dirs() as $dir) {
                $path = preg_replace('#/+#', '/', "$dir/$name");
                if (file_exists($path) && is_executable(dirname($path))) {
                    $this->cover_url  = 'coverart/'.rawurlencode(basename($path));
                    $this->cover_file = $path;
                    $size = @getimagesize($path);
                    if ($size && $size[0] > 0 && $size[1] > 0) {
                        $scale = min(video_img_width / $size[0], video_img_height / $size[1]);
                        $this->cover_scaled_width  = (int)floor($size[0] * $scale);
                        $this->cover_scaled_height = (int)floor($size[1] * $scale);
                    }
                    return;
                }
            }
        }
    }

/**
 * Plain values for the page (the browser escapes them when displaying)
 **/
    public function metadata() {
        global $Category_String;
        $has_imdb = strlen((string)$this->inetref) && $this->inetref != '00000000';
        return array(
            'intid'       => $this->intid,
            'title'       => (string)$this->title,
            'subtitle'    => (string)$this->subtitle,
            'season'      => (int)$this->season,
            'episode'     => (int)$this->episode,
            'playtime'    => nice_length($this->length * 60),
            'category'    => strlen($Category_String[$this->category] ?? '') ? $Category_String[$this->category] : t('Uncategorized'),
            'category_id' => (int)$this->category,
            'genres'      => array_map('intval', $this->genres),
            'browse'      => (int)$this->browse,
            'inetref'     => $has_imdb ? (string)$this->inetref : '',
            'imdb_url'    => $has_imdb && function_exists('makeImdbWebUrl') ? makeImdbWebUrl($this->inetref) : '',
            'plot'        => (string)$this->plot,
            'rating'      => (string)$this->rating,
            'director'    => (string)$this->director,
            'year'        => (string)$this->year,
            'userrating'  => (string)$this->userrating,
            'length'      => (int)$this->length,
            'showlevel'   => (int)$this->showlevel,
        );
    }

    public function save() {
        global $db;
        $db->query('UPDATE videometadata
                       SET plot       = ?,
                           category   = ?,
                           rating     = ?,
                           title      = ?,
                           subtitle   = ?,
                           season     = ?,
                           episode    = ?,
                           director   = ?,
                           inetref    = ?,
                           year       = ?,
                           userrating = ?,
                           length     = ?,
                           showlevel  = ?,
                           filename   = ?,
                           coverfile  = ?,
                           browse     = ?
                     WHERE intid      = ?',
                    $this->plot,
                    $this->category,
                    $this->rating,
                    $this->title,
                    $this->subtitle,
                    $this->season,
                    $this->episode,
                    $this->director,
                    $this->inetref,
                    $this->year,
                    $this->userrating,
                    $this->length,
                    $this->showlevel,
                    $this->filename,
                    strlen((string)$this->coverfile_db) ? $this->coverfile_db : 'No Cover',
                    $this->browse,
                    $this->intid
                    );

        $db->query('DELETE FROM videometadatagenre WHERE idvideo = ?', $this->intid);
        foreach ($this->genres as $genre)
            $db->query('INSERT INTO videometadatagenre (idvideo, idgenre) VALUES (?, ?)', $this->intid, $genre);
    }
}
