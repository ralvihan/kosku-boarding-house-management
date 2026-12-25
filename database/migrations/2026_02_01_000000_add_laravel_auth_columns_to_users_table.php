<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        $addEmailVerifiedAt = ! Schema::hasColumn('users', 'email_verified_at');
        $addRememberToken = ! Schema::hasColumn('users', 'remember_token');
        $addPhone = ! Schema::hasColumn('users', 'phone');
        $addAvatarFile = ! Schema::hasColumn('users', 'avatar_file');
        $addIsSuperAdmin = ! Schema::hasColumn('users', 'is_super_admin');

        if (! $addEmailVerifiedAt && ! $addRememberToken && ! $addPhone && ! $addAvatarFile && ! $addIsSuperAdmin) {
            return;
        }

        Schema::table('users', function (Blueprint $table) use (
            $addEmailVerifiedAt,
            $addRememberToken,
            $addPhone,
            $addAvatarFile,
            $addIsSuperAdmin,
        ) {
            if ($addEmailVerifiedAt) {
                $table->timestamp('email_verified_at')->nullable();
            }

            if ($addRememberToken) {
                $table->rememberToken();
            }

            if ($addPhone) {
                $table->string('phone', 20)->nullable();
            }

            if ($addAvatarFile) {
                $table->string('avatar_file', 64)->nullable();
            }

            if ($addIsSuperAdmin) {
                $table->boolean('is_super_admin')->default(false);
            }
        });
    }

    public function down(): void
    {
        // These columns may contain migrated account state, so rollback preserves them.
    }
};
