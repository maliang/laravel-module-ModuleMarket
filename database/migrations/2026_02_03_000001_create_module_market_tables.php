<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // 开发者表
        Schema::create('market_developers', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('user_id')->unique();
            $table->string('name');
            $table->string('slug')->unique();
            $table->string('email');
            $table->string('website')->nullable();
            $table->text('description')->nullable();
            $table->string('logo')->nullable();
            $table->tinyInteger('status')->default(0)->comment('0:待审核 1:已通过 2:已拒绝');
            $table->timestamp('verified_at')->nullable();
            $table->timestamps();

            $table->index('status');
        });

        // 模块分类表
        Schema::create('market_categories', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('parent_id')->nullable();
            $table->string('name');
            $table->string('slug')->unique();
            $table->string('icon')->nullable();
            $table->text('description')->nullable();
            $table->integer('sort')->default(0);
            $table->unsignedInteger('modules_count')->default(0);
            $table->timestamps();

            $table->index('parent_id');
        });

        // 模块表
        Schema::create('market_modules', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('developer_id');
            $table->unsignedBigInteger('category_id')->nullable();
            $table->string('name');
            $table->string('slug')->unique();
            $table->string('title');
            $table->text('summary')->nullable();
            $table->text('description')->nullable();
            $table->string('icon')->nullable();
            $table->json('screenshots')->nullable();
            $table->json('tags')->nullable();
            $table->string('homepage')->nullable();
            $table->string('repository')->nullable();
            $table->string('documentation')->nullable();
            $table->string('license')->default('MIT');
            $table->decimal('price', 10, 2)->default(0);
            $table->tinyInteger('status')->default(0)->comment('0:待审核 1:已发布 2:已下架');
            $table->unsignedInteger('downloads_count')->default(0);
            $table->unsignedInteger('ratings_count')->default(0);
            $table->decimal('rating_avg', 3, 2)->default(0);
            $table->timestamp('published_at')->nullable();
            $table->timestamps();

            $table->index('developer_id');
            $table->index('category_id');
            $table->index('status');
            $table->index('downloads_count');
            $table->index('rating_avg');
        });

        // 模块版本表
        Schema::create('market_module_versions', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('module_id');
            $table->string('version');
            $table->text('changelog')->nullable();
            $table->string('file_path');
            $table->unsignedBigInteger('file_size')->default(0);
            $table->string('file_hash')->nullable();
            $table->string('min_php_version')->nullable();
            $table->string('min_laravel_version')->nullable();
            $table->json('dependencies')->nullable();
            $table->tinyInteger('status')->default(0)->comment('0:待审核 1:已发布 2:已下架');
            $table->unsignedInteger('downloads_count')->default(0);
            $table->timestamps();

            $table->unique(['module_id', 'version']);
            $table->index('status');
        });

        // 模块下载记录表
        Schema::create('market_module_downloads', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('module_id');
            $table->unsignedBigInteger('version_id');
            $table->unsignedBigInteger('user_id')->nullable();
            $table->string('ip', 45)->nullable();
            $table->timestamps();

            $table->index('module_id');
            $table->index('version_id');
            $table->index('user_id');
        });

        // 模块评分表
        Schema::create('market_module_ratings', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('module_id');
            $table->unsignedBigInteger('user_id');
            $table->tinyInteger('rating')->comment('1-5');
            $table->text('review')->nullable();
            $table->tinyInteger('status')->default(1)->comment('0:待审核 1:已通过 2:已拒绝');
            $table->timestamps();

            $table->unique(['module_id', 'user_id']);
            $table->index('status');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('market_module_ratings');
        Schema::dropIfExists('market_module_downloads');
        Schema::dropIfExists('market_module_versions');
        Schema::dropIfExists('market_modules');
        Schema::dropIfExists('market_categories');
        Schema::dropIfExists('market_developers');
    }
};
