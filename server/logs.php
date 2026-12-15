<?php
require '../includes/layout.php';
require '../includes/logs_ui.php';
require_role(['server','admin']);
render_activity_logs_page(false);
