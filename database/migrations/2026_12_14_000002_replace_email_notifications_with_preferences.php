<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            // Preferências de e-mail dos avisos. Nulo = padrão (tudo ligado), ver User::notificationPreferences().
            $table->json('notification_preferences')->nullable()->after('email_verified_at');
            // Substituída pelas preferências: era só ligado/desligado, e todos estavam ligados.
            $table->dropColumn('email_notifications');
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->boolean('email_notifications')->default(true)->after('email_verified_at');
            $table->dropColumn('notification_preferences');
        });
    }
};
