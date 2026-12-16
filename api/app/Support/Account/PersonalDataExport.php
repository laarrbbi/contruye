<?php

namespace App\Support\Account;

use App\Models\AssistantConversation;
use App\Models\AssistantCreditEntry;
use App\Models\AssistantTrace;
use App\Models\AuditLog;
use App\Models\CustomTask;
use App\Models\FinancialScenario;
use App\Models\Invoice;
use App\Models\NewsletterSubscriber;
use App\Models\Order;
use App\Models\QuizAttempt;
use App\Models\Review;
use App\Models\User;
use App\Models\UserOffer;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Everything the platform holds about a person, as one JSON document: the
 * right of access and portability (RGPD arts. 15 and 20). Course material is
 * not theirs to export; their own records are.
 *
 * Every table that holds a person's data is either exported (SECTIONS) or left
 * out for a stated reason (LEFT_OUT): PersonalDataExportTest fails when a new
 * one is neither. Inside an exported table a few things stay out, each for its
 * reason: a quiz's or the exam's answers (with the scores, they would give the
 * key away), a session's id and contents and the newsletter's link tokens
 * (each works as a key), and the assistant's internal workings for a question
 * (the course pieces it read, its guards' flags, an error's text): the
 * question and the answer are in the conversation, the cost in the questions.
 */
final class PersonalDataExport
{
    /** Table → the section of the export that carries it. */
    public const SECTIONS = [
        'users' => 'account',
        'orders' => 'orders',
        'enrollments' => 'enrollments',
        'lesson_progress' => 'lessons',
        'quiz_attempts' => 'quiz_attempts',
        'checklist_item_user' => 'checklist',
        'custom_tasks' => 'tasks',
        'financial_scenarios' => 'scenarios',
        'reviews' => 'reviews',
        'assistant_conversations' => 'assistant.conversations',
        'assistant_messages' => 'assistant.conversations',
        'assistant_credit_ledger' => 'assistant.credits',
        'assistant_traces' => 'assistant.questions',
        'user_offers' => 'offers',
        'sessions' => 'devices',
        'newsletter_subscribers' => 'newsletter',
        'audit_logs' => 'records',
    ];

    /** Table → why it is not in the export. */
    public const LEFT_OUT = [
        'password_reset_tokens' => 'a password reset link: a credential, stored hashed, valid for an hour',
        'personal_access_tokens' => 'API tokens: credentials, and none is issued (the app signs in with a session)',
        'legal_parameter_changes' => "an admin's edits to the legal parameters, not a student's data",
        'template_reference_changes' => "an admin's edits to the templates' reference values, not a student's data",
        'companies' => "the company directory: a company's contact details, not a user's",
        'partners' => "the academy's partners: a company's contact details, not a user's",
    ];

    /** @return array<string, mixed> */
    public static function for(User $user): array
    {
        $user->loadMissing('province');

        return [
            'exported_at' => now()->toISOString(),
            'account' => [
                'name' => $user->name,
                'email' => $user->email,
                'phone' => $user->phone,
                'locale' => $user->locale,
                'province' => $user->province?->localizedName(),
                'created_at' => self::iso($user->created_at),
                'email_verified_at' => self::iso($user->email_verified_at),
                // The offers' e-mails: refused on this date, or still accepted.
                'offer_emails_opted_out_at' => self::iso($user->offer_emails_opted_out_at),
            ],
            'billing' => [
                'name' => $user->billing_name,
                'fiscal_id' => $user->billing_nif,
                'address' => $user->billing_address,
            ],
            'orders' => $user->orders()->with(['course', 'orderModules.module', 'invoice', 'coupon'])->oldest()->orderBy('id')->get()->map(fn (Order $order) => [
                'id' => $order->id,
                'course' => $order->course?->localizedTitle(),
                'scope' => $order->scope,
                'modules' => $order->orderModules->map(fn ($line) => $line->module?->localizedTitle())->filter()->values(),
                'amount_eur' => $order->amount,
                'discount_percent' => $order->discount_percent,
                'coupon' => $order->coupon?->code,
                'method' => $order->method,
                'status' => $order->status,
                'note_from_the_academy' => $order->admin_note,
                'created_at' => self::iso($order->created_at),
                'receipt_uploaded_at' => self::iso($order->receipt_uploaded_at),
                'paid_at' => self::iso($order->paid_at),
                'refunded_eur' => $order->refunded_c === null ? null : $order->refunded_c / 100,
                'refunded_at' => self::iso($order->refunded_at),
                'disputed_at' => self::iso($order->disputed_at),
                'invoice' => $order->invoice?->number,
            ])->values(),
            'enrollments' => $user->enrollments()->with(['course', 'module'])->oldest()->orderBy('id')->get()->map(fn ($enrollment) => [
                'course' => $enrollment->course?->localizedTitle(),
                'module' => $enrollment->module?->localizedTitle(),
                'since' => self::iso($enrollment->created_at),
                'expires_at' => self::iso($enrollment->expires_at),
            ])->values(),
            'lessons' => $user->lessonProgress()->with('lesson')->oldest()->orderBy('id')->get()->map(fn ($progress) => [
                'lesson' => $progress->lesson?->localizedTitle(),
                'first_opened_at' => self::iso($progress->created_at),
                'video_position_seconds' => $progress->last_position_seconds,
                'completed_at' => self::iso($progress->completed_at),
            ])->values(),
            'quiz_attempts' => QuizAttempt::query()->where('user_id', $user->id)->with('quiz')->oldest('started_at')->orderBy('id')->get()->map(fn (QuizAttempt $attempt) => [
                'quiz' => $attempt->quiz?->localizedTitle(),
                'started_at' => self::iso($attempt->started_at),
                'submitted_at' => self::iso($attempt->submitted_at),
                'score' => $attempt->score,
                'total' => $attempt->total,
                'passed' => $attempt->submitted_at === null ? null : (bool) $attempt->passed,
            ])->values(),
            'checklist' => $user->checkedChecklistItems()->orderBy('checklist_item_user.created_at')->orderBy('checklist_item_user.id')->get()->map(fn ($item) => [
                'step' => $item->localizedText(),
                'checked_at' => self::iso($item->pivot->created_at),
            ])->values(),
            'tasks' => CustomTask::query()->where('user_id', $user->id)->with('module')->oldest()->orderBy('id')->get()->map(fn (CustomTask $task) => [
                'module' => $task->module?->localizedTitle(),
                'task' => $task->body,
                'done' => $task->is_done,
                'created_at' => self::iso($task->created_at),
            ])->values(),
            'scenarios' => FinancialScenario::query()->where('user_id', $user->id)->oldest()->orderBy('id')->get()->map(fn (FinancialScenario $scenario) => [
                'name' => $scenario->name,
                'inputs' => $scenario->inputs,
                'created_at' => self::iso($scenario->created_at),
                'updated_at' => self::iso($scenario->updated_at),
            ])->values(),
            'reviews' => Review::query()->where('user_id', $user->id)->with('course')->oldest()->orderBy('id')->get()->map(fn (Review $review) => [
                'course' => $review->course?->localizedTitle(),
                'rating' => $review->rating,
                'text' => $review->body,
                'status' => $review->status,
                'note_from_the_academy' => $review->admin_note,
                'created_at' => self::iso($review->created_at),
                'approved_at' => self::iso($review->approved_at),
            ])->values(),
            'assistant' => [
                'conversations' => AssistantConversation::query()->where('user_id', $user->id)
                    ->with(['messages' => fn ($query) => $query->oldest()->orderBy('id')])
                    ->oldest()->orderBy('id')->get()
                    ->map(fn (AssistantConversation $conversation) => [
                        'title' => $conversation->title,
                        'created_at' => self::iso($conversation->created_at),
                        'messages' => $conversation->messages->map(fn ($message) => [
                            'from' => $message->role,
                            'text' => $message->content,
                            'at' => self::iso($message->created_at),
                        ])->values(),
                    ])->values(),
                'credits' => AssistantCreditEntry::query()->where('user_id', $user->id)->oldest()->orderBy('id')->get()->map(fn (AssistantCreditEntry $entry) => [
                    'change' => $entry->delta,
                    'reason' => $entry->reason,
                    'month' => $entry->period,
                    'note' => $entry->note,
                    'at' => self::iso($entry->created_at),
                ])->values(),
                // One line per question asked: when, which model answered, and what it cost.
                'questions' => AssistantTrace::query()->where('user_id', $user->id)->oldest()->orderBy('id')->get()->map(fn (AssistantTrace $trace) => [
                    'at' => self::iso($trace->created_at),
                    'model' => $trace->model,
                    'status' => $trace->status,
                    'credits' => $trace->credits,
                ])->values(),
            ],
            'offers' => UserOffer::query()->where('user_id', $user->id)->oldest()->orderBy('id')->get()->map(fn (UserOffer $offer) => [
                'moment' => $offer->stage,
                'reached_at' => self::iso($offer->triggered_at),
                'emailed_at' => self::iso($offer->emailed_at),
                'seen_at' => self::iso($offer->seen_at),
                'clicked_at' => self::iso($offer->clicked_at),
                'dismissed_at' => self::iso($offer->dismissed_at),
            ])->values(),
            // The devices signed in: where from and with what, never the session itself.
            'devices' => DB::table('sessions')->where('user_id', $user->id)->orderByDesc('last_activity')->get(['ip_address', 'user_agent', 'last_activity'])->map(fn (object $session) => [
                'ip' => $session->ip_address,
                'browser' => UserAgent::browser($session->user_agent),
                'system' => UserAgent::os($session->user_agent),
                'user_agent' => $session->user_agent,
                'last_active_at' => Carbon::createFromTimestamp($session->last_activity)->toISOString(),
            ])->values(),
            'newsletter' => self::newsletter($user),
            'records' => self::records($user),
        ];
    }

    /** @return array<string, mixed>|null */
    private static function newsletter(User $user): ?array
    {
        $subscriber = NewsletterSubscriber::query()->where('email', mb_strtolower(trim($user->email)))->first();

        return $subscriber === null ? null : [
            'status' => $subscriber->status,
            'source' => $subscriber->source,
            'language' => $subscriber->locale,
            'signed_up_at' => self::iso($subscriber->created_at),
            'signed_up_from_ip' => $subscriber->consent_ip,
            'confirmation_sent_at' => self::iso($subscriber->confirmation_sent_at),
            'confirmed_at' => self::iso($subscriber->confirmed_at),
            'confirmed_from_ip' => $subscriber->confirmed_ip,
            'unsubscribed_at' => self::iso($subscriber->unsubscribed_at),
        ];
    }

    /**
     * What the platform recorded about the person: their own actions, and what
     * was done to their account, their orders and their invoices — by them, by
     * the academy or by the platform itself. Never which admin did it: that is
     * another person's data.
     */
    private static function records(User $user): Collection
    {
        $orderIds = $user->orders()->pluck('id');
        $subjects = [
            $user->getMorphClass() => collect([$user->id]),
            (new Order)->getMorphClass() => $orderIds,
            (new Invoice)->getMorphClass() => Invoice::query()->whereIn('order_id', $orderIds)->pluck('id'),
        ];

        return AuditLog::query()
            ->where(function ($query) use ($user, $subjects) {
                $query->where('user_id', $user->id);

                foreach ($subjects as $type => $ids) {
                    $query->orWhere(fn ($about) => $about->where('auditable_type', $type)->whereIn('auditable_id', $ids));
                }
            })
            ->oldest()
            ->orderBy('id')
            ->get()
            ->map(fn (AuditLog $log) => [
                'action' => $log->action,
                'by' => match ($log->user_id) {
                    $user->id => 'you',
                    null => 'the platform',
                    default => 'the academy',
                },
                'details' => $log->meta ?: null,
                'at' => self::iso($log->created_at),
            ])
            ->values();
    }

    private static function iso(?\DateTimeInterface $at): ?string
    {
        return $at === null ? null : Carbon::instance($at)->toISOString();
    }
}
