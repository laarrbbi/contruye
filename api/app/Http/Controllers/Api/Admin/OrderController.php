<?php

namespace App\Http\Controllers\Api\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\RefundOrderRequest;
use App\Http\Requests\RejectOrderRequest;
use App\Http\Resources\AdminOrderResource;
use App\Mail\PaymentConfirmedMail;
use App\Mail\ReceiptRejectedMail;
use App\Models\AuditLog;
use App\Models\Order;
use App\Support\BusinessCalendar;
use App\Support\Like;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Symfony\Component\HttpFoundation\StreamedResponse;

class OrderController extends Controller
{
    public function index(Request $request): AnonymousResourceCollection
    {
        $perPage = $this->perPage($request);

        return AdminOrderResource::collection($this->filteredQuery($request)->paginate($perPage));
    }

    /**
     * Stream the (filtered) orders as a CSV download. Its times are Madrid's
     * (the business calendar), like every date the owner reads: in UTC, an
     * order paid at 00:30 on 1 January was the previous year's.
     */
    public function export(Request $request): StreamedResponse
    {
        $query = $this->filteredQuery($request);
        $time = fn (?CarbonInterface $instant): ?string => $instant === null
            ? null
            : CarbonImmutable::instance($instant)->setTimezone(BusinessCalendar::timezone())->format('Y-m-d H:i');

        return response()->streamDownload(function () use ($query, $time) {
            $out = fopen('php://output', 'w');
            // UTF-8 BOM so Excel opens accents (á, ñ…) correctly.
            fwrite($out, "\xEF\xBB\xBF");
            fputcsv($out, [
                __('ID'),
                __('Date'),
                __('Customer'),
                __('Email'),
                __('Phone'),
                __('Course'),
                __('Amount'),
                __('Currency'),
                __('Method'),
                __('Status'),
                __('Paid at'),
                __('Admin note'),
            ]);

            $query->lazy(200)->each(function (Order $order) use ($out, $time) {
                fputcsv($out, [
                    $order->id,
                    $time($order->created_at),
                    $order->user?->name,
                    $order->user?->email,
                    $order->user?->phone,
                    $order->course?->localizedTitle(),
                    $order->amount,
                    $order->currency,
                    $order->method,
                    $order->status,
                    $time($order->paid_at),
                    $order->admin_note,
                ]);
            });

            fclose($out);
        }, 'pedidos-'.BusinessCalendar::dayOf(now()).'.csv', [
            'Content-Type' => 'text/csv; charset=UTF-8',
        ]);
    }

    private function filteredQuery(Request $request)
    {
        // What the list offers, and a search that is a line of text: a typo
        // was an empty list that looked like «no orders», an array a 500.
        $filters = $request->validate([
            'status' => ['nullable', Rule::in([...Order::STATUSES, 'disputed'])],
            'method' => ['nullable', Rule::in(Order::METHODS)],
            'search' => ['nullable', 'string', 'max:100'],
        ]);
        $query = Order::query()->with(['user', 'course']);

        $status = $filters['status'] ?? null;

        // «En disputa» is not a status: an order the buyer's bank disputes,
        // until the dispute is closed.
        if ($status === 'disputed') {
            $query->whereNotNull('disputed_at');
        } elseif ($status) {
            $query->where('status', $status);
        }

        // Receipts to review are a queue: the buyer who has waited longest
        // comes first. Every other view reads newest first.
        if ($status === 'awaiting_review') {
            $query->orderBy('receipt_uploaded_at')->orderBy('id');
        } else {
            $query->latest()->latest('id');
        }

        if ($method = $filters['method'] ?? null) {
            $query->where('method', $method);
        }

        // «0» is a search too, never read as no search.
        if (($search = $filters['search'] ?? null) !== null) {
            $query->whereHas('user', function ($user) use ($search) {
                $user->where(function ($q) use ($search) {
                    $q->where('name', 'like', Like::contains($search))
                        ->orWhere('email', 'like', Like::contains($search));
                });
            });
        }

        return $query;
    }

    public function show(Order $order): AdminOrderResource
    {
        return AdminOrderResource::make($order->load(['user', 'course', 'orderModules.module', 'invoice']));
    }

    /**
     * Stream the privately stored receipt file.
     */
    public function receipt(Order $order): StreamedResponse
    {
        $disk = Storage::disk('local');

        abort_if(
            $order->receipt_path === null || ! $disk->exists($order->receipt_path),
            404,
            __('No receipt has been uploaded for this order.'),
        );

        return $disk->response($order->receipt_path);
    }

    public function approve(Request $request, Order $order): AdminOrderResource|JsonResponse
    {
        if ($order->status !== 'awaiting_review') {
            return response()->json([
                'message' => __('Only orders awaiting review can be approved.'),
            ], 409);
        }

        // The transition, its audit entry and the queued mail commit together:
        // a failed queue write used to leave the order paid with no mail, and
        // a second click was refused because the order was no longer pending.
        // From `awaiting_review` only, under the order's lock: an approval
        // that crosses a rejection leaves the rejection standing.
        DB::transaction(function () use ($request, $order): void {
            if ($order->markPaidAndEnroll(['awaiting_review'])) {
                AuditLog::record($request->user(), 'order.approved', $order);
                Mail::to($order->user)->queue(new PaymentConfirmedMail($order));
            }
        });

        // Approved twice (a double click, two admins): the order is paid,
        // which is what was asked. Anything else changed it in between.
        if ($order->refresh()->status !== 'paid') {
            return response()->json([
                'message' => __('Only orders awaiting review can be approved.'),
            ], 409);
        }

        return AdminOrderResource::make($order->load(['user', 'course']));
    }

    public function reject(RejectOrderRequest $request, Order $order): AdminOrderResource|JsonResponse
    {
        if ($order->status !== 'awaiting_review') {
            return response()->json([
                'message' => __('Only orders awaiting review can be rejected.'),
            ], 409);
        }

        $reason = $request->validated('reason');

        // The note, the audit entry and the mail go with the transition, in
        // its transaction, and only when it happens: a rejection that crosses
        // an approval used to e-mail the buyer that a paid order was refused.
        $rejected = DB::transaction(function () use ($request, $order, $reason): bool {
            // Releases the coupon use the order was holding.
            if (! $order->markFailed(['awaiting_review'])) {
                return false;
            }

            $order->update(['admin_note' => $reason]);
            AuditLog::record($request->user(), 'order.rejected', $order, ['reason' => $reason]);
            Mail::to($order->user)->queue(new ReceiptRejectedMail($order, $reason));

            return true;
        });

        if (! $rejected) {
            return response()->json([
                'message' => __('Only orders awaiting review can be rejected.'),
            ], 409);
        }

        return AdminOrderResource::make($order->load(['user', 'course']));
    }

    /**
     * Manually grant the enrollment (e.g. cash payment at the office).
     */
    public function grant(Request $request, Order $order): AdminOrderResource|JsonResponse
    {
        if ($order->status === 'paid') {
            return response()->json([
                'message' => __('This order has already been paid.'),
            ], 409);
        }

        // Its money went back: access is given again with a new order.
        if ($order->status === 'refunded') {
            return response()->json([
                'message' => __('This order was refunded.'),
            ], 409);
        }

        // The transition, its audit entry and the queued mail commit together:
        // a failed queue write used to leave the order paid with no mail, and
        // a second click was refused because the order was no longer pending.
        DB::transaction(function () use ($request, $order): void {
            if ($order->markPaidAndEnroll()) {
                AuditLog::record($request->user(), 'order.granted', $order);
                Mail::to($order->user)->queue(new PaymentConfirmedMail($order));
            }
        });

        return AdminOrderResource::make($order->load(['user', 'course']));
    }

    /**
     * Record a refund given by hand (a transfer, a Bizum, cash) and close the
     * access the order opened. A card payment is refunded in Stripe, whose
     * webhook closes the order by itself; this records it when it does not.
     * It moves no money.
     */
    public function refund(RefundOrderRequest $request, Order $order): AdminOrderResource|JsonResponse
    {
        if ($order->status !== 'paid') {
            return response()->json([
                'message' => __('Only paid orders can be refunded.'),
            ], 409);
        }

        $reason = $request->validated('reason');

        DB::transaction(function () use ($request, $order, $reason): void {
            if ($order->markRefunded($order->amount * 100)) {
                $order->update(['admin_note' => $reason]);
                AuditLog::record($request->user(), 'order.refunded', $order, ['source' => 'admin', 'reason' => $reason]);
            }
        });

        return AdminOrderResource::make($order->load(['user', 'course', 'orderModules.module', 'invoice']));
    }
}
