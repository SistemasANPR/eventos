<?php

declare(strict_types=1);

/*
 * Event landing texts (plan 022): block validation errors, editor messages and panel labels.
 * The fixed labels of the public page live in `public.php`.
 */
return [
    // Public sponsors and lodging pages (plan 041): the cover that each page's template brings.
    'pages' => [
        'hide_directory' => 'Hide the directory',
        'show_directory' => 'Show the directory',
        'directory_saved' => 'Directory updated.',
        'edit_page' => 'Edit page',
        'view_page' => 'View page',
        'sponsors' => ['title' => 'Sponsors', 'subtitle' => 'The organizations that make this event possible.'],
        'lodgings' => ['title' => 'Lodging', 'subtitle' => 'Recommended hotels and accommodations for your stay.'],
    ],
    'errors' => [
        'invalid' => 'The value is not valid.',
        'required' => 'This field is required.',
        'unknown_field' => 'The block does not accept this field.',
        'locale_not_offered' => 'The event does not offer this language.',
        'too_long' => 'It cannot exceed :max characters.',
        'too_many' => 'It cannot have more than :max items.',
        'too_many_blocks' => 'The landing cannot have more than :max blocks.',
        'too_many_images' => 'The landing cannot use more than :max images.',
        'one_header' => 'The landing can only have one header and one footer.',
        'category_not_found' => 'The category does not exist in this event.',
        'too_many_categories' => 'The landing cannot have more than :max category blocks.',
        'sponsor_category_not_found' => 'The sponsor category does not exist in this event.',
        'sponsor_categories_required' => 'Pick at least one category.',
        'too_many_sponsors_blocks' => 'The landing cannot have more than :max sponsor blocks.',
        'too_large' => 'The landing content cannot exceed :max KB.',
        'block_type' => 'The block type is not valid.',
        'anchor_taken' => 'Another block or a section of the page already uses that anchor. Choose another one.',
        'url_https' => 'The link must be an external https address.',
        'link' => 'The link must be an external https address or an anchor of the page (for example #dates).',
        'video_url' => 'Paste the address of a YouTube or Vimeo video (for example https://www.youtube.com/watch?v=... or https://vimeo.com/123456789).',
        'map_query' => 'Enter the address or the name of the place for the map (up to 200 characters, on a single line).',
        'version_image_missing' => 'An image of that version no longer exists: it cannot be restored.',
        'template_name' => 'Enter a name of up to :max characters.',
        'template_empty' => 'There is nothing to save: choose a section or a landing with content.',
        'template_event_specific' => 'This template cannot be saved: it includes a proposal category or sponsors of chosen categories, which belong to this event.',
        'template_limit' => 'The organization already has the maximum of :max templates. Delete one to save another.',
        'template_not_for_calls' => 'Templates are saved from the event landing.',
        'template_gone' => 'The template no longer exists.',
        'version_gone' => 'That version no longer exists.',
        'image_not_found' => 'The image does not exist in this landing.',
        'image_limit' => 'The landing already has :max images; remove one before uploading another.',
        'image_in_use' => 'The image is in the published version; remove it from the blocks and update first.',
        'nothing_to_discard' => 'The landing has no published version yet: there is nothing to go back to.',
        'version_conflict' => 'The landing changed since you opened it. Reload the editor to see the latest version.',
    ],
    'editor' => [
        'navigation' => 'Design landing',
        'title' => 'Landing of :name',
        'call_title' => 'Editor of :call · :name',
        'page_title' => 'Editor of :page · :name',
        'saved' => 'Draft saved.',
        'published' => 'Landing updated.',
        'discarded' => 'Changes discarded.',
        'template_saved' => 'Template saved.',
        'template_deleted' => 'Template deleted.',
        'version_restored' => 'Version restored as a draft. Review it and publish whenever you want.',
        'image_uploaded' => 'Image uploaded.',
        'failed' => 'The landing could not be saved.',
        'unavailable' => 'The editor is not available in this build.',
    ],
];
