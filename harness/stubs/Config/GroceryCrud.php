<?php

namespace Config;

// Harness stub: upstream keeps Config/ out of git. Values follow Grocery CRUD's defaults.
class GroceryCrud
{
    public $default_language = 'English';
    public $date_format = 'us-date';
    public $default_per_page = 25;
    public $paging_options = ['10', '25', '50', '100'];
    public $environment = 'development';
    public $xss_clean = false;
    public $character_limiter = 30;
    public $default_text_editor = 'ckeditor';
    public $text_editor_type = 'full';
    public $default_theme = 'flexigrid';
}
