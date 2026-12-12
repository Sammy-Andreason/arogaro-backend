<?php

namespace App\Models;

use App\Enums\AccountStatus;
use App\Enums\ReportReason;
use App\Enums\ReportStatus;
use Database\Factories\ReportFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\DB;
use LogicException;

/**
 * A member's complaint about another member. Kept as evidence, so it outlives either account.
 */
#[Fillable(['reported_id', 'reason', 'details'])]
class Report extends Model
{
    /** @use HasFactory<ReportFactory> */
    use HasFactory;

    /**
     * New reports start open. Mirrors the migration default so unsaved models agree with the database.
     *
     * @var array<string, mixed>
     */
    protected $attributes = [
        'status' => ReportStatus::Open->value,
    ];

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'reporter_id' => 'integer',
            'reported_id' => 'integer',
            'reason' => ReportReason::class,
            'status' => ReportStatus::class,
            'resolved_at' => 'datetime',
        ];
    }

    /**
     * Null once the reporting member's account has been deleted.
     *
     * @return BelongsTo<User, $this>
     */
    public function reporter(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reporter_id');
    }

    /**
     * Null once the reported member's account has been deleted.
     *
     * @return BelongsTo<User, $this>
     */
    public function reported(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reported_id');
    }

    /**
     * @return BelongsTo<Admin, $this>
     */
    public function resolver(): BelongsTo
    {
        return $this->belongsTo(Admin::class, 'resolved_by');
    }

    /**
     * The latest `chat.report_conversation_length` messages between the reporter and the reported member, oldest first,
     * with their senders. Found by the pair, not by {@see UserMatch::visibleTo()}, because report-and-block hides the
     * match from its members while staff still need to read it. Empty when the two never matched or either account was
     * deleted.
     *
     * @return Collection<int, Message>
     */
    public function conversation(): Collection
    {
        $match = $this->reporter_id === null || $this->reported_id === null
            ? null
            : UserMatch::forPair($this->reporter_id, $this->reported_id)->first();

        return $match?->latestMessages((int) config('chat.report_conversation_length'))->load('sender') ?? new Collection;
    }

    /**
     * Whether either member of the match has reported the other, which is what lets staff open its conversation.
     */
    public static function existsBetweenMembersOf(UserMatch $match): bool
    {
        return static::query()->forPair($match->user_one_id, $match->user_two_id)->exists();
    }

    /**
     * Reports between two members, filed by either against the other, whichever order their ids are given in.
     */
    #[Scope]
    protected function forPair(Builder $query, int $aId, int $bId): void
    {
        $query->where(fn (Builder $pair) => $pair->where(['reporter_id' => $aId, 'reported_id' => $bId])
            ->orWhere(fn (Builder $reverse) => $reverse->where(['reporter_id' => $bId, 'reported_id' => $aId])));
    }

    #[Scope]
    protected function open(Builder $query): void
    {
        $query->where('status', ReportStatus::Open);
    }

    public function isOpen(): bool
    {
        return $this->status === ReportStatus::Open;
    }

    /**
     * Close the report with a single conditional update, so two staff members cannot both resolve it.
     *
     * @throws LogicException When the outcome is Open or the report was already resolved.
     */
    public function resolve(Admin $admin, ReportStatus $outcome, ?string $note = null): void
    {
        if ($outcome === ReportStatus::Open) {
            throw new LogicException('A report cannot be resolved as open.');
        }

        $updated = static::whereKey($this->id)
            ->where('status', ReportStatus::Open)
            ->update([
                'status' => $outcome,
                'resolved_by' => $admin->id,
                'resolved_at' => now(),
                'resolution_note' => $note,
            ]);

        if ($updated === 0) {
            throw new LogicException('Report already resolved.');
        }

        $this->refresh();
    }

    /**
     * Close the report and, when given, move the reported member to an account status, all in one transaction.
     * The report is resolved first, so a lost race throws before the member is touched.
     *
     * @throws LogicException When the outcome is Open or the report was already resolved.
     */
    public function resolveWithMemberStatus(Admin $admin, ReportStatus $outcome, ?AccountStatus $memberStatus = null, ?string $note = null): void
    {
        DB::transaction(function () use ($admin, $outcome, $memberStatus, $note): void {
            $this->resolve($admin, $outcome, $note);

            if ($memberStatus !== null) {
                $this->reported?->changeStatus($memberStatus);
            }
        });
    }
}
