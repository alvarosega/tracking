<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        $schema = Schema::connection('supervisor');

        if (!$schema->hasTable('innovaciones')) {
            $schema->create('innovaciones', function (Blueprint $table): void {
                $table->id();
                $table->string('producto_norm', 255)->nullable()->index();
                $table->string('titulo', 255);
                $table->text('descripcion')->nullable();
                $table->string('mes_campana', 7)->index();
                $table->date('fecha_inicio')->nullable();
                $table->date('fecha_fin')->nullable();
                $table->boolean('destacado')->default(false);
                $table->unsignedInteger('orden')->default(0);
                $table->boolean('is_active')->default(true)->index();
                $table->unsignedBigInteger('created_by')->nullable();
                $table->timestamps();
            });
        }

        if (!$schema->hasTable('innovacion_fotos')) {
            $schema->create('innovacion_fotos', function (Blueprint $table): void {
                $table->id();
                $table->foreignId('innovacion_id')->constrained('innovaciones')->cascadeOnDelete();
                $table->string('photo_path', 255);
                $table->string('caption', 150)->nullable();
                $table->unsignedInteger('orden')->default(0);
                $table->timestamps();
            });
        }
    }

    public function down(): void
    {
        $schema = Schema::connection('supervisor');
        $schema->dropIfExists('innovacion_fotos');
        $schema->dropIfExists('innovaciones');
    }
};
