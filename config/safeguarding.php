<?php

/*
 * The safeguarding concern report, the same as Poimen's.
 *
 * Any active leader in a church can send one; only that church's Safeguarding
 * Lead (see App\Support\Safeguarding\ConcernReportAccess) can list, open or
 * delete them, and only they are told one has arrived. The answers are never
 * written to the database: the server renders them straight into an encrypted
 * PDF on the church's private storage and throws them away.
 */
return [
    // Never the public disk: nothing under here may have a URL. Under tenancy
    // this is the church's own folder (storage/tenant<id>/app).
    'report_disk' => 'local',
    'report_directory' => 'safeguarding-reports',
];
