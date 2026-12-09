<?php

declare(strict_types=1);

namespace Modules\KnowledgeSharing\Application\Services;

use App\Actions\Audit\WriteAuditLogAction;
use App\Enums\AuditEventType;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Modules\KnowledgeSharing\Contracts\Data\KnowledgeStatus;
use Modules\KnowledgeSharing\Domain\Models\KnowledgeAttachment;
use Modules\KnowledgeSharing\Domain\Models\KnowledgeItem;
use Modules\KnowledgeSharing\Domain\Models\KnowledgeRevision;
use Modules\KnowledgeSharing\Domain\Models\KnowledgeSetting;
use Throwable;

/**
 * What the author does with their knowledge (ADR 0068):
 *
 *   draft      written and kept; only the author sees it
 *   submitted  sent to the central institution; the author can no longer change it, only withdraw it
 *   returned   sent back with the reason; the author corrects it and sends it again
 *
 * Changing an item that is already published never touches what readers see:
 * the change is a new version, and the published one stays until the central
 * reviewer approves the new one.
 */
class KnowledgeItems
{
    public const MAX_ATTACHMENTS = 5;

    public const MAX_ATTACHMENT_KB = 10240;

    public const ATTACHMENT_FORMATS = ['pdf', 'doc', 'docx', 'xls', 'xlsx', 'ppt', 'pptx', 'jpg', 'jpeg', 'png'];

    private const DISK = 'local';

    public function __construct(
        private readonly KnowledgeAccess $access,
        private readonly KnowledgeNotifier $notifier,
        private readonly WriteAuditLogAction $audit,
    ) {}

    /**
     * Keep what the author wrote, as a draft or sent for review.
     *
     * @param  array{shared_as?: string, title: string, summary?: ?string, body: string, category_id: string, language: string}  $data
     * @param  array<int, UploadedFile>  $files  new files
     * @param  array<int, string>  $keep  ids of the files already there that stay
     */
    public function save(User $actor, ?KnowledgeItem $item, array $data, array $files, array $keep, bool $submit): KnowledgeItem
    {
        $stored = [];
        $orphans = [];

        try {
            $saved = DB::transaction(function () use ($actor, $item, $data, $files, $keep, $submit, &$stored, &$orphans): KnowledgeItem {
                if ($item === null) {
                    $sharedAs = (string) ($data['shared_as'] ?? KnowledgeItem::AS_INDIVIDUAL);
                    $item = KnowledgeItem::query()->create([
                        'reference_number' => $this->reference(),
                        'author_user_id' => $actor->getKey(),
                        'organization_id' => $this->access->organizationOf($actor),
                        'shared_as' => $sharedAs,
                        'language' => $data['language'],
                    ]);
                    $previous = null;
                } else {
                    $item = KnowledgeItem::query()->whereKey($item->getKey())->lockForUpdate()->firstOrFail();
                    $previous = $item->latestRevision()->with('attachments')->first();
                }

                if ($previous?->status === KnowledgeStatus::Submitted) {
                    throw $this->invalid('title', 'waiting_for_review');
                }

                $content = [
                    'title' => trim($data['title']),
                    'summary' => filled($data['summary'] ?? null) ? trim((string) $data['summary']) : null,
                    'body' => $this->plain($data['body']),
                    'category_id' => $data['category_id'],
                    'language' => $data['language'] === 'en' ? 'en' : 'am',
                ];

                if ($previous !== null && $previous->status->editable()) {
                    // The same version, corrected: files the author took off go with it.
                    $revision = $previous;
                    $revision->fill($content)->save();
                    foreach ($revision->attachments as $attachment) {
                        if (! in_array($attachment->id, $keep, true)) {
                            $orphans[] = [$attachment->disk, $attachment->path];
                            $attachment->delete();
                        }
                    }
                } else {
                    // A first version, or a new version of something already decided: the earlier files the author kept come along.
                    $revision = KnowledgeRevision::query()->create([
                        ...$content,
                        'item_id' => $item->id,
                        'number' => ((int) $item->revisions()->max('number')) + 1,
                        'status' => KnowledgeStatus::Draft,
                        'created_by' => $actor->getKey(),
                    ]);
                    foreach ($previous?->attachments ?? [] as $attachment) {
                        if (in_array($attachment->id, $keep, true)) {
                            KnowledgeAttachment::query()->create([
                                'revision_id' => $revision->id, 'disk' => $attachment->disk, 'path' => $attachment->path,
                                'original_name' => $attachment->original_name, 'mime_type' => $attachment->mime_type, 'size_bytes' => $attachment->size_bytes,
                            ]);
                        }
                    }
                }

                foreach ($files as $file) {
                    $path = $file->store("knowledge-sharing/{$item->id}", self::DISK);
                    if ($path === false) {
                        throw $this->invalid('files', 'upload_failed');
                    }
                    $stored[] = $path;
                    KnowledgeAttachment::query()->create([
                        'revision_id' => $revision->id, 'disk' => self::DISK, 'path' => $path,
                        'original_name' => mb_substr($file->getClientOriginalName(), 0, 255),
                        'mime_type' => $file->getMimeType(), 'size_bytes' => (int) $file->getSize(),
                    ]);
                }
                if ($revision->attachments()->count() > self::MAX_ATTACHMENTS) {
                    throw $this->invalid('files', 'too_many_files', ['max' => self::MAX_ATTACHMENTS]);
                }

                if ($submit) {
                    $from = $revision->status->value;
                    $revision->forceFill([
                        'status' => KnowledgeStatus::Submitted,
                        'submitted_at' => now(),
                        'due_at' => now()->addDays(KnowledgeSetting::current()->review_days),
                        'reviewed_by' => null, 'reviewed_at' => null, 'review_comment' => null,
                    ])->save();
                    $this->audit->execute(AuditEventType::KnowledgeSubmitted, $actor, $item, $item->organization_id, ['status' => $from], [
                        'status' => KnowledgeStatus::Submitted->value, 'reference_number' => $item->reference_number,
                        'revision' => $revision->number, 'shared_as' => $item->shared_as, 'title' => $revision->title,
                    ]);
                }
                // A returned version that is corrected but not sent yet stays "returned", so the reason stays in front of the author.

                $item->forceFill(['latest_revision_id' => $revision->id])->save();

                return $item;
            });
        } catch (Throwable $exception) {
            // Nothing was saved: the files written for it must not stay behind.
            Storage::disk(self::DISK)->delete($stored);

            throw $exception;
        }

        $this->deleteUnused($orphans);
        if ($submit) {
            $this->notifier->toReviewers($saved);
        }

        return $saved;
    }

    /** Take a version back before the central reviewer decides it. */
    public function withdraw(User $actor, KnowledgeItem $item): KnowledgeItem
    {
        return DB::transaction(function () use ($actor, $item): KnowledgeItem {
            $locked = KnowledgeItem::query()->whereKey($item->getKey())->lockForUpdate()->firstOrFail();
            $revision = $locked->latestRevision()->lockForUpdate()->first();
            if ($revision === null || $revision->status !== KnowledgeStatus::Submitted) {
                throw $this->invalid('status', 'not_waiting');
            }
            $revision->forceFill(['status' => KnowledgeStatus::Draft, 'submitted_at' => null, 'due_at' => null])->save();
            $this->audit->execute(AuditEventType::KnowledgeWithdrawn, $actor, $locked, $locked->organization_id,
                ['status' => KnowledgeStatus::Submitted->value], ['status' => KnowledgeStatus::Draft->value, 'revision' => $revision->number]);

            return $locked;
        });
    }

    /**
     * Throw away what is not published: the whole item when it never was, or
     * only the unfinished new version when an earlier one is published.
     * Returns false when the item itself is gone.
     */
    public function discard(User $actor, KnowledgeItem $item): bool
    {
        $orphans = [];
        $kept = DB::transaction(function () use ($actor, $item, &$orphans): bool {
            $locked = KnowledgeItem::query()->whereKey($item->getKey())->lockForUpdate()->firstOrFail();
            $revision = $locked->latestRevision()->with('attachments')->first();
            if ($revision === null || $revision->status === KnowledgeStatus::Submitted) {
                throw $this->invalid('status', 'waiting_for_review');
            }
            $audit = ['reference_number' => $locked->reference_number, 'revision' => $revision->number, 'title' => $revision->title];

            if ($locked->first_published_at === null) {
                foreach ($locked->revisions()->with('attachments')->get() as $each) {
                    foreach ($each->attachments as $attachment) {
                        $orphans[] = [$attachment->disk, $attachment->path];
                    }
                }
                $this->audit->execute(AuditEventType::KnowledgeDiscarded, $actor, $locked, $locked->organization_id, $audit, ['item' => 'deleted']);
                $locked->delete();

                return false;
            }
            if (! $revision->status->editable() && $revision->status !== KnowledgeStatus::Rejected) {
                throw $this->invalid('status', 'nothing_to_discard');
            }
            foreach ($revision->attachments as $attachment) {
                $orphans[] = [$attachment->disk, $attachment->path];
            }
            $revision->delete();
            $locked->forceFill(['latest_revision_id' => $locked->revisions()->orderByDesc('number')->value('id')])->save();
            $this->audit->execute(AuditEventType::KnowledgeDiscarded, $actor, $locked, $locked->organization_id, $audit, ['item' => 'kept']);

            return true;
        });

        $this->deleteUnused($orphans);

        return $kept;
    }

    /**
     * Delete stored files no version names any more.
     *
     * @param  array<int, array{0: string, 1: string}>  $files  disk and path
     */
    public function deleteUnused(array $files): void
    {
        foreach ($files as [$disk, $path]) {
            if (! KnowledgeAttachment::query()->where('path', $path)->exists()) {
                Storage::disk($disk ?: self::DISK)->delete($path);
            }
        }
    }

    /** Plain text only: tags are dropped, line ends made the same, trailing space removed. */
    private function plain(string $text): string
    {
        $text = str_replace(["\r\n", "\r"], "\n", strip_tags($text));

        return trim((string) preg_replace("/[ \t]+\n/", "\n", $text));
    }

    private function reference(): string
    {
        $alphabet = 'ABCDEFGHJKLMNPQRSTUVWXYZ23456789';
        for ($attempt = 0; $attempt < 20; $attempt++) {
            $code = '';
            for ($i = 0; $i < 8; $i++) {
                $code .= $alphabet[random_int(0, strlen($alphabet) - 1)];
            }
            $reference = 'KS-'.$code;
            if (! KnowledgeItem::query()->where('reference_number', $reference)->exists()) {
                return $reference;
            }
        }

        throw $this->invalid('title', 'reference_failed');
    }

    /** @param array<string, string|int> $params */
    private function invalid(string $field, string $key, array $params = []): ValidationException
    {
        return ValidationException::withMessages([$field => __("knowledge_sharing::messages.errors.{$key}", $params)]);
    }
}
