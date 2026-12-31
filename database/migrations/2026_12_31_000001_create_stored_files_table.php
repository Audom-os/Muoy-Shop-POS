<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Product photos, for hosts that do not keep files (see App\Support\DatabaseFiles). Empty everywhere else. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('stored_files', function (Blueprint $table) {
            $table->id();
            $table->string('path', 190)->unique();
            $table->string('mime', 100);
            $table->unsignedInteger('size');
            $table->rawColumn('contents', 'mediumblob'); // up to 16 MB; a plain blob stops at 64 KB
            $table->dateTime('created_at');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('stored_files');
    }
};
