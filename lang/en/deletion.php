<?php

declare(strict_types=1);

return [
    'actions' => [
        'delete' => 'Delete',
        'confirm' => 'Delete permanently',
        'delete_selected' => 'Delete selected',
    ],

    // «Type “Congress 2027” to confirm»: the exact text that is asked for.
    'confirm_label' => 'Type “:text” to confirm',
    'confirm_help' => 'This action cannot be undone.',

    // Lists what is deleted: “12 submissions, 31 participants and 45 files”.
    'and' => 'and',
    'nothing' => 'no other data',

    'event' => [
        'heading' => 'Delete event',
        'warning' => 'You are about to delete this event forever, with everything in it: :counts. Its files and images are deleted too. If you only want it to stop showing, archive it: deleting cannot be undone.',
        'notice_blocked' => 'This event has :count published privacy notice(s). They are legal evidence that cannot be deleted, so the event cannot be deleted. Archive it instead.',
        'done' => 'Event deleted.',
    ],

    'call' => [
        'heading' => 'Delete call',
        'warning' => 'You are about to delete this call forever, with everything that belongs to it: :counts. The files of its submissions are deleted too. The event’s forms, topics and categories are kept. If you only want to stop receiving submissions, close it: deleting cannot be undone.',
        'done' => 'Call deleted.',
    ],

    'submission' => [
        'heading' => 'Delete submission',
        'warning' => 'You are about to delete this submission forever, with everything that belongs to it: :counts. Its files are deleted too. This action cannot be undone.',
        'done' => 'Submission deleted.',
    ],

    'submissions' => [
        'heading' => 'Delete selected submissions',
        'warning' => 'You are about to delete the selected submissions forever, with everything that belongs to them: :counts. Their files are deleted too. This action cannot be undone.',
        'confirm_word' => 'Type “:text” (in capitals) to confirm',
        'done' => 'Submissions deleted.',
    ],

    // One key per kind of data that is deleted; the warning joins them with their amount.
    'counts' => [
        'submissions' => '{1} :count submission|[2,*] :count submissions',
        'participants' => '{1} :count participant|[2,*] :count participants',
        'files' => '{1} :count file|[2,*] :count files',
        'assignments' => '{1} :count reviewer assignment|[2,*] :count reviewer assignments',
        'reviews' => '{1} :count review|[2,*] :count reviews',
        'status_changes' => '{1} :count status change|[2,*] :count status changes',
        'calls' => '{1} :count call|[2,*] :count calls',
        'landings' => '{1} :count landing|[2,*] :count landings',
        'speakers' => '{1} :count speaker|[2,*] :count speakers',
        'activities' => '{1} :count activity|[2,*] :count activities',
        'lodgings' => '{1} :count lodging|[2,*] :count lodgings',
        'sponsors' => '{1} :count sponsor|[2,*] :count sponsors',
    ],

    'errors' => [
        'confirmation' => 'The text does not match. Type “:expected” exactly to confirm.',
        'too_many' => 'You can delete up to :max submissions at a time.',
        'published_notice' => 'The event has a published privacy notice, which is legal evidence and cannot be deleted. Archive it instead of deleting it.',
    ],
];
