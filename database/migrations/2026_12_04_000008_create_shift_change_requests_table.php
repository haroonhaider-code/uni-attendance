<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Yeh migration shift_change_requests table banati hai (Haroon,
     * 2026-12-04). Ek row per request. Status flow: pending ->
     * head_approved (Department Head, pehla step) -> approved
     * (HR/Admin, final — sirf yeh step employee ki shift badalta
     * hai) | rejected (dono mein se kisi bhi step par final).
     * from_shift_id / to_shift_id: jis shift SE (filing ke waqt
     * capture) aur jis shift KO jana hai — dono nullable-on-delete:
     * shift delete karne se request history kabhi delete nahi honi
     * chahiye. effective_from: nayi shift kis date se shuru hogi.
     * Final approval date due ho to change foran lagta hai, warna
     * rozana `shift-changes:apply-due` command us date par lagata
     * hai (applied_at batata hai ke asal mein kab laga).
     * head_decided_*: pehla step (Department Head) ka faisla;
     * decided_*: final (HR/Admin) ka faisla. Approved requests HI
     * shift history hain: from -> to, effective date aur dono
     * deciders hamesha rehte hain. Kuch bhi khamoshi se overwrite
     * nahi hota — employee ki shift_id sirf final-approval
     * transaction ke andar badalti hai, aur audit entry
     * ('shift-change.applied') old -> new record karti hai.
     * Duplicate backstop (migration 2026_12_04_000002 wala pattern,
     * corrections jaisa): (employee_id, effective_from) par partial
     * unique index live statuses ke liye — ek employee ki ek
     * effective date par zyada se zyada EK live request. Rejection
     * ke baad dobara file karna allowed rehta hai (rejected rows
     * index mein nahi). Table bilkul nayi hai, is liye violation
     * check ki zaroorat nahi. MySQL: index par NO-OP (MySQL mein
     * partial index nahi hota). MySQL supported target NAHI hai
     * (laptop par SQLite, university server par PostgreSQL); early
     * return sirf is liye hai taake migration kisi stray MySQL
     * connection par crash na kare.
     *
     *
     *
     *
     */
    /**
     * Migration aage barhao: shift_change_requests table banao aur live (pending/head_approved/approved) partial unique index lagao.
     */
    public function up(): void
    {
        Schema::create('shift_change_requests', function (Blueprint $table) {
            $table->id();
            $table->foreignId('employee_id')->constrained()->cascadeOnDelete();
            $table->foreignId('from_shift_id')->nullable()->constrained('shifts')->nullOnDelete();
            $table->foreignId('to_shift_id')->constrained('shifts')->cascadeOnDelete();
            $table->date('effective_from');
            $table->string('reason', 1000);
            $table->string('status')->default('pending');
            $table->foreignId('head_decided_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('head_decided_at')->nullable();
            $table->text('head_decision_note')->nullable();
            $table->foreignId('decided_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('decided_at')->nullable();
            $table->text('decision_note')->nullable();
            $table->timestamp('applied_at')->nullable();
            $table->timestamps();

            $table->index(['employee_id', 'status']);
        });

        $driver = Schema::getConnection()->getDriverName();
        if ($driver !== 'mysql') {
            DB::statement('DROP INDEX IF EXISTS shift_changes_live_unique');
            DB::statement("CREATE UNIQUE INDEX shift_changes_live_unique ON shift_change_requests (employee_id, effective_from) WHERE status IN ('pending', 'head_approved', 'approved')");
            $this->verifyLiveIndexDefinition();
        }
    }

    /**
     * Rollback: live index hata kar shift_change_requests table hatao.
     */
    public function down(): void
    {
        $driver = Schema::getConnection()->getDriverName();
        if ($driver !== 'mysql') {
            DB::statement('DROP INDEX IF EXISTS shift_changes_live_unique');
        }

        Schema::dropIfExists('shift_change_requests');
    }

    /**
     * Live index ki definition verify karo — uski WHERE clause mein
     * teeno live statuses hone chahiye, warna duplicate protection
     * khamoshi se ghalat hogi (migration 2026_12_04_000002 wala
     * trap).
     */
    private function verifyLiveIndexDefinition(): void
    {
        $def = $this->indexDefinition('shift_changes_live_unique');
        if (! str_contains($def, 'pending') || ! str_contains($def, 'head_approved') || ! str_contains($def, 'approved')) {
            throw new \RuntimeException("Migration 000008: the live shift-change index was created with the wrong definition: {$def} — expected a partial unique index on (employee_id, effective_from) WHERE status IN ('pending', 'head_approved', 'approved').");
        }
    }

    /** Partial index ki live definition, driver-neutral. */
    private function indexDefinition(string $index): string
    {
        $driver = Schema::getConnection()->getDriverName();
        if ($driver === 'sqlite') {
            return (string) (DB::selectOne("SELECT sql FROM sqlite_master WHERE type = 'index' AND name = ?", [$index])?->sql ?? '');
        }

        return (string) (DB::selectOne('SELECT indexdef AS sql FROM pg_indexes WHERE indexname = ?', [$index])?->sql ?? '');
    }
};
