<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
 * An index of the PDFs and nothing else. No answer, name, branch or submitter
 * is stored here: the report itself lives only in the encrypted PDF.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('safeguarding_concern_reports', function (Blueprint $table) {
            $table->id();
            $table->string('file_path');
            $table->timestamp('received_at');
            $table->timestamp('opened_at')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('safeguarding_concern_reports');
    }
};
