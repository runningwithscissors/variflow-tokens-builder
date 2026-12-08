<?php

/**
 * The editor's copy on Craft: EE's language file (lib/builder-lang.php, every
 * variflow_builder_ed_* string) with these in place of the ones that name EE's things. Keys are
 * without the prefix.
 */
return [
    'no_preview' => 'This entry has no page to preview yet (its section needs a URI format or a preview target).',
    'save_state_warn_tip' => 'The entry saves, with a warning. Show them.',
    'motion_no_css' => 'Nothing played: the page\'s template doesn\'t output {{ variflowMotionCss() }}, so the site won\'t play these entrances either. Add it once, in the page\'s <head>.',
    'motion_no_css_design' => 'Nothing played: the page\'s template doesn\'t output {{ variflowBuilderCss() }} (or {{ variflowBuilderMotionCss() }}), so the site won\'t play these entrances either. Add it once, in the page\'s <head>.',
    'canvas_unavailable' => 'This entry can\'t be previewed: Craft gave the editor no preview URL.',
    'canvas_nested' => 'This page is inside a Matrix field, and nested entries have no preview of their own: edit it in Plan below.',
    'canvas_no_url' => 'This entry has no page to preview: give its section a URI format or a preview target (Settings › Sections).',
    'canvas_preview_off' => 'Previews are turned off for this section.',
    'canvas_channel_settings' => 'Open the section\'s settings',
    'canvas_error' => 'The preview answered with an error (%s).',
    'entries_why_channel' => 'Not in %s',
    'entries_off_status' => 'Not shown while it\'s disabled',
    'entries_channel' => 'Section',
    'entries_all_channels' => 'All sections',
    'thumb_gone' => 'This file isn\'t in Assets any more',
    // The summary beside the field's button (Craft only).
    'summary_none' => 'No sections yet.',
    'summary_one' => '1 section.',
    'summary_many' => '%d sections.',
];
