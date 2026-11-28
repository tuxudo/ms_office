<?php

use Illuminate\Database\Schema\Blueprint;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Capsule\Manager as Capsule;

class MsOfficeAddSuiteOfficeGeneration extends Migration
{
    public function up()
    {
        $schema = Capsule::schema();

        $schema->table('ms_office', function (Blueprint $table) {
            $table->integer('suite_office_generation')->nullable();
            $table->index('suite_office_generation');
        });

        // Backfill so mismatch widget/listing align before clients re-check in.
        // Word → Excel → PowerPoint → Outlook → OneNote (same order as client script).
        Capsule::connection()->update(
            "UPDATE ms_office SET suite_office_generation = COALESCE("
            . "NULLIF(word_office_generation, 0), "
            . "NULLIF(excel_office_generation, 0), "
            . "NULLIF(powerpoint_office_generation, 0), "
            . "NULLIF(outlook_office_generation, 0), "
            . "NULLIF(onenote_office_generation, 0)"
            . ") WHERE suite_office_generation IS NULL OR suite_office_generation = 0"
        );
    }

    public function down()
    {
        $schema = Capsule::schema();

        $schema->table('ms_office', function (Blueprint $table) {
            $table->dropIndex(['suite_office_generation']);
            $table->dropColumn('suite_office_generation');
        });
    }
}
