<?php
/**
 * Schedule a custom recording by manually specifying various search options
 *
 * @license     GPL
 *
 * @package     MythWeb
 * @subpackage  TV
 *
 **/

// Set the desired page title
    $page_title = 'MythWeb - '.t('Custom Schedule');

// Custom headers
    $headers[] = '<link rel="stylesheet" type="text/css" href="'.skin_url.'/tv_schedule.css">';

// Print the page header
    require 'modules/_shared/tmpl/'.tmpl.'/header.php';

// Create the help Popups
    global $Categories;
//    Search Type Help
    if (!empty($Categories)) {

        $SearchTypeTitle = t('Search Type Help');
        $TitleSearchTitle = t('Title Search:');
        $TitleSearch = t('Search all program titles containing the Title text below');
        $KeywordSearchTitle = t('Keyword Search:');
        $KeywordSearch = t('Search all program keywords for a match against search phrase below');
        $PeopleSearchTitle = t('People Search:');
        $PeopleSearch = t('Search for all actors contained in a recording for a match against search phrase below');
        $PowerSearchTitle = t('Power Search:');
        $PowerSearch = t('Search will perform complex SQL queries against the database as per the search phrase below');

        $SearchTypeHelp = <<<EOF
<table width="400" style="background-color: #003060;" border="1" cellpadding="0" cellspacing="0">
<tr>
    <td><table width="400" style="background-color: #003060;" class="small" cellpadding="5" cellspacing="5">
        <tr>
            <h3>$SearchTypeTitle</h3>
            <b>$TitleSearchTitle</b> <br>$TitleSearch<br>
            <b>$KeywordSearchTitle</b> <br>$KeywordSearch<br>
            <b>$PeopleSearchTitle</b> <br>$PeopleSearch<br>
            <b>$PowerSearchTitle</b> <br>$PowerSearch
        </tr>
    </td>
</tr>
</table>
EOF;
}

//    Recording Options Help

    if (!empty($Categories)) {

        $RecordingOptionsTitle = t('Recording Options Help');
        $TitleSearchTitle = t('Title:');
        $TitleSearch = t('Searches will be performed against the title of all TV shows');
        $SearchPhraseTitle = t('Search Phrase:');
        $SearchPhrase = t('Depending on the Search type this is where you enter actual main search commands');
        $AdditionalTablesTitle = t('Allowed Tables').':';
        $AdditionalTables = t('Allows you to search through other database tables when using a power search');
        $CommandsTitle = t('Commands:');
        $Commands1 = t('Allows you to match any string of any length (including zero length)');
        $Commands2 = t('Allows you to match on a single character');

        $MoreInfo = t('For more information on the Power Search please go to:');

        $RecordingOptionsHelp = <<<EOF
<table width="400" style="background-color: #003060;" border="1" cellpadding="0" cellspacing="0">
<tr>
    <td><table width="400" style="background-color: #003060;" class="small" cellpadding="5" cellspacing="5">
        <tr>
            <h3>$RecordingOptionsTitle</h3>
            <b>$TitleSearchTitle</b> <br>$TitleSearch<br>
            <b>$SearchPhraseTitle</b> <br>$SearchPhrase<br>
            <b>$AdditionalTablesTitle</b> <br>$AdditionalTables<br>
            <b>$CommandsTitle</b>
            <ul>
                <li><b>%: </b>$Commands1</li>
                <li><b>_: </b>$Commands2</li>
            </ul>

            $MoreInfo
            http://www.mythtv.org/wiki/Custom_Recording
        </tr>
    </td>
</tr>
</table>
EOF;
}

// Print the page contents
?>

<script type="text/javascript">
<!--

// Swaps visibility of the standard/power options lists
    function show_options(id, show) {
        var e = document.getElementById(id);
        e.style.display = show ? '' : 'none';
        if (show)
            e.classList.remove('hidden');
    }

    function toggle_options() {
        var checked = function (id) { return document.getElementById(id).checked; };
        var power   = checked('searchtype_power');
        show_options('standard_options', !power);
        show_options('power_options',    power);
    // Get the search type
        var label = document.getElementById('search_type');
        if (checked('searchtype_title'))
            label.innerHTML = '<?php echo str_replace("'", "\\'", t('$1 Search', t('Title'))) ?>';
        else if (checked('searchtype_keyword'))
            label.innerHTML = '<?php echo str_replace("'", "\\'", t('$1 Search', t('Keyword'))) ?>';
        else if (checked('searchtype_people'))
            label.innerHTML = '<?php echo str_replace("'", "\\'", t('$1 Search', t('People'))) ?>';
        else if (power)
            label.innerHTML = '<?php echo str_replace("'", "\\'", t('$1 Search', t('Power'))) ?>';
        if (!power)
            show_options('test_results', false);
    }

// Shows or hides a reference list
    function toggle_list(id, link) {
        var list = document.getElementById(id);
        var show = list.style.display === 'none';
        list.style.display = show ? '' : 'none';
        link.textContent   = show ? <?php echo json_encode(t('Hide list'), JSON_HEX_TAG) ?> : <?php echo json_encode(t('Show list'), JSON_HEX_TAG) ?>;
        link.setAttribute('aria-expanded', show);
    }

// Runs the power search without saving it
    function run_test_query() {
        var form    = document.forms.custom_schedule;
        var button  = document.getElementById('test_query');
        var results = document.getElementById('test_results');
        var data    = new FormData(form);
        data.append('test_query', '1');
        button.disabled     = true;
        results.textContent = <?php echo json_encode(t('Running query...'), JSON_HEX_TAG) ?>;
        show_options('test_results', true);
        fetch(form.getAttribute('action'), { method: 'POST', body: data, credentials: 'same-origin' })
            .then(function (response) {
                return response.text().then(function (text) {
                    if (!response.ok)
                        throw new Error(response.status === 403 ? text : 'HTTP ' + response.status);
                    results.innerHTML = text;
                });
            })
            .catch(function (error) {
                results.textContent = <?php echo json_encode(t('The test could not be run:'), JSON_HEX_TAG) ?> + ' ' + error.message;
            })
            .then(function () {
                button.disabled = false;
                results.scrollIntoView({ block: 'nearest' });
            });
    }
// -->
</script>

    <div id="schedule">

        <form name="custom_schedule" method="post" action="<?php echo root_url ?>tv/schedules/custom<?php if ($schedule->recordid) echo '/'.urlencode($schedule->recordid) ?>">

        <div class="x-options">
            <h3><?php echo t('Schedule Options') ?>:</h3>

            <ul>
<?php       if ($schedule->recordid) { ?>
                <li><input type="radio" class="radio" name="record" value="0" id="record_never">
                    <label for="record_never"><?php echo t('Cancel this schedule.') ?></label></li>
<?php       } ?>
                <li><input type="radio" class="radio" name="record" value="<?php echo rectype_always ?>" id="record_always"<?php
                        if ($schedule->type == rectype_always) echo ' CHECKED' ?>>
                    <label for="record_always"><?php echo t('rectype-long: always') ?></label></li>
                <li><input type="radio" class="radio" name="record" value="<?php echo rectype_daily ?>" id="rectype_daily"<?php
                        if ($schedule->type == rectype_daily) echo ' CHECKED' ?>>
                    <label for="rectype_daily"><?php echo t('rectype-long: finddaily') ?></label></li>
                <li><input type="radio" class="radio" name="record" value="<?php echo rectype_weekly ?>" id="rectype_weekly"<?php
                        if($schedule->type == rectype_weekly) echo ' CHECKED' ?>>
                    <label for="rectype_weekly"><?php echo t('rectype-long: findweekly') ?></label></li>
                <li><input type="radio" class="radio" name="record" value="<?php echo rectype_findone ?>" id="rectype_findone"<?php
                        if ($schedule->type == rectype_findone) echo ' CHECKED' ?>>
                    <label for="rectype_findone"><?php echo t('rectype-long: findone') ?></label></li>
            </ul>
        </div>

        <div class="x-options">
            <h3><a <?php echo show_popup('SearchTypeHelp',$SearchTypeHelp) ?>><?php echo t('Search Type') ?>:</a></h3>

            <ul>
                <li><input type="radio" class="radio" name="searchtype" value="<?php echo searchtype_title ?>" id="searchtype_title"<?php
                        if (empty($schedule->search) || $schedule->search == searchtype_title) echo ' CHECKED'
                        ?> onclick="toggle_options()">
                    <label for="searchtype_title"><?php echo t('Title Search') ?></label></li>
                <li><input type="radio" class="radio" name="searchtype" value="<?php echo searchtype_keyword ?>" id="searchtype_keyword"<?php
                        if ($schedule->search == searchtype_keyword) echo ' CHECKED'
                        ?> onclick="toggle_options()">
                    <label for="searchtype_keyword"><?php echo t('Keyword Search') ?></label></li>
                <li><input type="radio" class="radio" name="searchtype" value="<?php echo searchtype_people ?>" id="searchtype_people"<?php
                        if ($schedule->search == searchtype_people) echo ' CHECKED'
                        ?> onclick="toggle_options()">
                    <label for="searchtype_people"><?php echo t('People Search') ?></label></li>
                <li><input type="radio" class="radio" name="searchtype" value="<?php echo searchtype_power ?>" id="searchtype_power"<?php
                        if ($schedule->search == searchtype_power) echo ' CHECKED'
                        ?> onclick="toggle_options()">
                    <label for="searchtype_power"><?php echo t('Power Search') ?></label></li>
            </ul>

        </div>

        <div class="x-options">
            <h3><a <?php echo show_popup('RecordingOptionsHelp',$RecordingOptionsHelp) ?>><?php echo t('Recording Options') ?>:</a></h3>

            <dl id="title_options" class="x-long">
                <dt><?php echo t('Title') ?>:&nbsp;</dt>
                <dd><input type="text" name="title" value="<?php echo html_entities($schedule->edit_title) ?>" size="24">
                    (<span id="search_type"><?php echo t('$1 Search', $schedule->search_type) ?></span>)</dd>
            </dl>
            <dl id="standard_options" class="x-long<?php if ($schedule->search == searchtype_power) echo ' hidden' ?>">
                <dt><?php echo t('Search Phrase') ?>:&nbsp;</dt>
                <dd><input type="text" name="search_phrase" value="<?php echo html_entities($schedule->description) ?>" size="30"></dd>
            </dl>
            <dl id="power_options" class="x-long" <?php if ($schedule->search != searchtype_power) echo ' style="display: none;"'; ?>>
                <dt><?php echo t('Allowed Tables') ?>:&nbsp;</dt>
                <dd>
                    <a href="#" id="tables_toggle" style="text-decoration: underline;" aria-expanded="false" onclick="toggle_list('tables_list', this); return false;"><?php echo t('Show list') ?></a>
<?php               if ($custom_joins) { ?>
                    <br><label><input type="checkbox" class="radio" style="width: auto;" name="keep_joins" value="1"<?php if ($keep_joins) echo ' CHECKED' ?>>
                        <?php echo t('Keep the existing joins of this schedule:') ?> <code><?php echo html_entities(ltrim($custom_joins, ', ')) ?></code></label>
<?php               } ?>
                </dd>

                <dd id="tables_list" style="display: none; clear: both; margin-left: 0;">
                    <div style="max-width: 70em; max-height: 28em; overflow: auto;">
                    <p><?php
                        echo t('Use a column as $1 in the search phrase, such as $2.', '<b>table.column</b>', "<code>people.name = 'Tom Hanks'</code>"), ' ',
                             t('Its table is added for you, but the search phrase has to link it to the program.'), ' ',
                             t('Put text in single quotes.') ?></p>
                    <table class="list small" width="100%" border="0" cellpadding="4" cellspacing="2">
                    <tr class="menu"><th align="left"><?php echo t('Table') ?></th><th align="left"><?php echo t('Columns') ?></th></tr>
<?php               custom_sql_print_tables() ?>
                    </table>
                    </div>
                </dd>

                <dt><?php echo t('Allowed Functions') ?>:&nbsp;</dt>
                <dd>
                    <a href="#" id="functions_toggle" style="text-decoration: underline;" aria-expanded="false" onclick="toggle_list('functions_list', this); return false;"><?php echo t('Show list') ?></a>
                </dd>

                <dd id="functions_list" style="display: none; clear: both; margin-left: 0;">
                    <div style="max-width: 70em;">
                    <table class="list small" width="100%" border="0" cellpadding="4" cellspacing="2">
                    <tr class="menu"><th align="left"><?php echo t('Type') ?></th><th align="left"><?php echo t('Allowed') ?></th></tr>
<?php               custom_sql_print_functions() ?>
                    </table>
                    </div>
                </dd>

                <dt><?php echo t('Search Phrase') ?>:&nbsp;</dt>
                <dd><textarea name="search_sql" rows="10" cols="48"><?php echo html_entities($schedule->description) ?></textarea></dd>

                <dd>
                <SELECT style="width: 335px;"name="sqlcommands">
                    <OPTION value="channel.chanid = '1003'"><?php echo t('Only one specific channel ID (Channel priority)') ?>
                    <OPTION value="channel.channum = '3'"><?php echo t('Only a certain channel number') ?>
                    <OPTION value="channel.callsign = 'ESPN'"><?php echo t('Only channels that carry a specific station') ?>
                    <OPTION value="channel.callsign LIKE 'HBO%'"><?php echo t('Match related callsigns') ?>
                    <OPTION value="channel.commmethod = -2"><?php echo t('Only channels marked as commercial free') ?>
                    <OPTION value="program.title LIKE 'CSI: %'"><?php echo t('Priority for all matching titles') ?>
                    <OPTION SELECTED value="program.hdtv > 0"><?php echo t('Only shows marked as HDTV') ?>
                    <OPTION value="program.closecaptioned > 0"><?php echo t('Close Captioned priority') ?>
                    <OPTION value="program.previouslyshown = 0"><?php echo t('New episodes only') ?>
                    <OPTION value="program.generic = 0"><?php echo t('Modify unidentified episodes') ?>
                    <OPTION value="program.first > 0"><?php echo t('First showing of each episode') ?>
                    <OPTION value="program.last > 0"><?php echo t('Last showing of each episode') ?>
                    <OPTION value="program.category = 'Reality'"><?php echo t('Priority for a category') ?>
                    <OPTION value="program.category_type = 'sports'"><?php echo t('Priority for a category type') ?>
                    <OPTION value="program.stars >= 0.75"><?php echo t('Modify priority by star rating (0.0 to 1.0 for movies only)') ?>
                    <OPTION value="program.first > 0 AND program.last > 0"><?php echo t('Priority when shown once') ?>
                    <OPTION value="program.hdtv > 0 AND program.starttime > DATE_SUB(program.endtime, INTERVAL 2 HOUR)"><?php echo t('Priority for HD shows under two hours') ?>
                    <OPTION value="program.category_type = 'movie' AND program.airdate >= 2006"><?php echo t('Priority for movies by the year of release') ?>
                    <OPTION value="program.category_type = 'movie' AND HOUR(program.starttime) < 6"><?php echo t('Prefer movies when shown at night') ?>
                </SELECT>

                <script language="Javascript">
                <!--
                function checkName(displayObj) {
                    if ( displayObj.value.length < 1 ) {
                        SQLquery = document.custom_schedule.sqlcommands.options[document.custom_schedule.sqlcommands.selectedIndex].value;
                        displayObj.value= SQLquery;
                        document.custom_schedule.sqlcommands.options.remove[document.custom_schedule.sqlcommands.selectedIndex]
                    }
                    else {
                        SQLquery = document.custom_schedule.sqlcommands.options[document.custom_schedule.sqlcommands.selectedIndex].value;
                        displayObj.value= displayObj.value + " AND " + SQLquery; 
                    }
                }

                // -->
                </script>
                <input type="button" style="width: 50px;"size="5" value="<?php echo t('Add') ?>" OnClick="checkName(search_sql);">
                </dd>
                <dd><input type="button" id="test_query" style="width: auto;" value="<?php echo t('Test Query') ?>" onclick="run_test_query()"></dd>
            </dl>

        </div>

        <div class="x-options">
            <h3><?php echo t('Find Date & Time Options') ?>:</h3>
            <dl class="clearfix">
               <dt><?php echo t('Find Day') ?>:</dt>
               <dd><?php day_select($schedule->findday) ?></dd>
               <dt><?php echo t('Find Time') ?>:</dt>
               <dd><input type="text" name="findtime" value="<?php echo html_entities($schedule->findtime) ?>" /></dd>
            </dl>
        </div>

        <div class="x-options">
<?php    require_once tmpl_dir.'_advanced_options.php' ?>
        </div>

        <div id="schedule_submit">
            <input type="submit" class="submit" name="save" value="<?php echo $schedule->recordid ? t('Save Schedule') : t('Create Schedule') ?>">
        </div>

        </form>

    </div>

    <div id="test_results" style="display: none; clear: both; margin: 10px; overflow-x: auto;"></div>

<?php

// Print the page footer
    require 'modules/_shared/tmpl/'.tmpl.'/footer.php';