<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** Times are seconds since 1970. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('reseller_options', function (Blueprint $table): void {
            $table->unsignedTinyInteger('id')->primary();
            $table->json('value');
        });
        DB::table('reseller_options')->insert(['id' => 1, 'value' => '{}']);

        Schema::create('reseller_sellers', function (Blueprint $table): void {
            $table->id();
            $table->unsignedInteger('user_id')->unique();
            // open; paused: nothing new, and what there is goes on; stopped: their servers are paused, too.
            $table->string('state', 10)->default('open');
            $table->string('reason', 300)->default('');
            // An amount that is missing has no limit.
            $table->json('limits');
            $table->json('eggs');
            $table->json('nodes');
            // The shop window: name, colours, pictures, sentences.
            $table->json('look');
            // Letters to their customers come from here. Empty: from the usual address of the panel.
            $table->string('sender', 191)->nullable();
            $table->string('domain', 191)->nullable()->unique();
            $table->string('domain_code', 40)->nullable();
            // waiting: not proved; proved: it is theirs; ready: it opens the panel, with a certificate; lost: it did, and does not any more.
            $table->string('domain_state', 10)->nullable();
            $table->string('domain_problem', 30)->nullable();
            $table->unsignedInteger('domain_since')->nullable();
            $table->unsignedInteger('domain_look_at')->nullable()->index();
            $table->unsignedTinyInteger('domain_misses')->default(0);
            // The host has said yes to this very name.
            $table->boolean('domain_ok')->default(false);
            // Since when the name servers of a proved name say that the TXT record is gone.
            $table->unsignedInteger('domain_gone_at')->nullable();
            // Who gave the share: nobody (an administrator), or the extension that sells it.
            $table->string('source', 60)->nullable();
            $table->unsignedInteger('version')->default(1);
            $table->unsignedInteger('created_at');
        });

        Schema::create('reseller_people', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('seller_id')->index();
            // Nobody has two sellers.
            $table->unsignedInteger('user_id')->unique();
            // Made because a customer let somebody onto a server.
            $table->boolean('guest')->default(false);
            // Set where an invitation of this seller has made the account itself, and nowhere else. Without it no account is ever deleted.
            $table->string('made', 40)->nullable();
            $table->string('note', 300)->default('');
            // Of their letters, where the panel itself does not have it. A panel comes with English only.
            $table->string('language', 10)->nullable();
            $table->unsignedInteger('invited_at')->nullable();
            // The first time they chose a password or signed in. Before that the seller does not see them.
            $table->unsignedInteger('joined_at')->nullable();
            $table->unsignedInteger('created_at');
        });

        Schema::create('reseller_invitations', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('seller_id');
            $table->unsignedInteger('user_id')->nullable()->index();
            $table->string('email', 191);
            $table->string('first', 100);
            $table->string('last', 100);
            $table->string('language', 10);
            $table->string('note', 300)->default('');
            $table->boolean('withdrawn')->default(false);
            $table->unsignedInteger('work_at')->nullable()->index();
            $table->unsignedInteger('sent_at');
            $table->unsignedInteger('created_at');
            $table->unique(['seller_id', 'email']);
        });

        Schema::create('reseller_plans', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('seller_id')->index();
            $table->string('name', 60);
            $table->string('text', 300)->default('');
            $table->json('size');
            $table->json('eggs');
            $table->unsignedInteger('position')->default(0);
            $table->unsignedInteger('version')->default(1);
        });

        Schema::create('reseller_servers', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('seller_id')->index();
            // Whose server it is: a customer, or the seller.
            $table->unsignedInteger('user_id')->nullable()->index();
            $table->unsignedInteger('server_id')->nullable()->unique();
            $table->string('server_uuid', 36)->nullable()->index();
            $table->unsignedBigInteger('plan_id')->nullable();
            $table->string('name', 191);
            $table->string('status', 12)->index();
            $table->json('spec');
            $table->string('problem', 40)->nullable();
            // Who paused it: seller, host. Null: nobody here.
            $table->string('paused_by', 10)->nullable();
            // The host keeps this one paused, whoever paused it first. Only the host takes that back.
            $table->boolean('held')->default(false);
            $table->string('reason', 300)->default('');
            $table->unsignedInteger('paused_at')->nullable();
            // Still to be told to the node: pause, open.
            $table->string('todo', 10)->nullable();
            $table->unsignedTinyInteger('tries')->default(0);
            $table->unsignedInteger('try_at')->nullable()->index();
            // One press of the button is one server.
            $table->string('press', 32)->unique();
            $table->unsignedInteger('created_at');
            $table->unsignedInteger('changed_at');
        });

        Schema::create('reseller_pictures', function (Blueprint $table): void {
            $table->string('id', 40)->primary();
            $table->unsignedBigInteger('seller_id')->index();
            $table->unsignedSmallInteger('width');
            $table->unsignedSmallInteger('height');
            $table->mediumText('data');
            $table->unsignedInteger('created_at');
        });

        Schema::create('reseller_messages', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('seller_id')->index();
            $table->string('title', 150);
            $table->text('text');
            // Numbers of accounts. Null: all customers there were at that moment.
            $table->json('people')->nullable();
            $table->boolean('letter')->default(true);
            $table->unsignedInteger('many')->default(0);
            // Up to this account the letters are on their way. Null: done.
            $table->unsignedInteger('sent_to')->nullable();
            $table->string('press', 32)->unique();
            $table->unsignedInteger('at');
        });

        Schema::create('reseller_log', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('seller_id')->index();
            // seller, host, or the panel by itself.
            $table->string('side', 10);
            $table->string('by', 191)->nullable();
            $table->string('what', 30);
            $table->json('facts');
            $table->unsignedInteger('at');
        });
    }

    public function down(): void
    {
        foreach (['log', 'messages', 'pictures', 'servers', 'plans', 'invitations', 'people', 'sellers', 'options'] as $table) {
            Schema::dropIfExists("reseller_$table");
        }
    }
};
