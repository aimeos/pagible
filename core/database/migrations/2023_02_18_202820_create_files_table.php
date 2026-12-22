<?php

/**
 * @license MIT, https://opensource.org/license/mit
 */


use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Reverse the migrations.
     *
     * @return void
     */
    public function down()
    {
        Schema::connection(\Aimeos\Cms\DB::name())->dropIfExists('cms_files');
    }

    /**
     * Creates the Files table with logical-disk and UUID-owner lookup columns.
     *
     * @return void
     */
    public function up()
    {
        Schema::connection(\Aimeos\Cms\DB::name())->create('cms_files', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->string('tenant_id');
            $table->string('disk', 15)->default('public');
            $table->string('mime', 100);
            $table->string('lang', 5)->nullable();
            $table->string('name');
            $table->string('tag', 40)->default('');
            $table->string('path');
            $table->json('previews');
            $table->unsignedInteger('kbytes')->default(0);
            $table->json('description');
            $table->json('transcription');
            $table->json('focus')->nullable();
            $table->uuid('latest_id')->nullable();
            $table->string('editor');
            $table->softDeletes();
            $table->timestamps();

            $table->index(['mime', 'tenant_id']);
            $table->index(['tag', 'tenant_id']);
            $table->index(['deleted_at', 'tenant_id']);
            $table->index(['latest_id']);
            $table->index(['tenant_id', 'id'], 'cms_files_tenant_id_id_index');
            $table->index(['tenant_id', 'kbytes']);
        });
    }
};
