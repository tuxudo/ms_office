<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Capsule\Manager as Capsule;

class MsOfficeNormalizeChannelAndRetailLabels extends Migration
{
    public function up()
    {
        // Align legacy channel names with process() aliases / listing filters
        Capsule::connection()->statement(
            "UPDATE ms_office SET channelname = 'Beta' WHERE channelname = 'InsiderFast'"
        );
        Capsule::connection()->statement(
            "UPDATE ms_office SET channelname = 'Preview' WHERE channelname = 'External'"
        );
        Capsule::connection()->statement(
            "UPDATE ms_office SET channelname = 'Current' WHERE channelname = 'Production'"
        );
        // Legacy retail string lacked "Home" — listing %Home% missed these rows
        Capsule::connection()->statement(
            "UPDATE ms_office SET vl_license_type = 'Office 2011 Home License' WHERE vl_license_type = 'Office 2011 License'"
        );
    }

    public function down()
    {
        // Irreversible data normalization — no-op
    }
}
