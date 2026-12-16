<?php

namespace App\Services;

use App\Models\Order;
use LogicException;

/**
 * Computes the financial body of an invoice from a paid order.
 *
 * All course prices include IVA (the final price a consumer must be shown,
 * and what the order stores), so the net / IVA breakdown is derived
 * backwards from the gross amounts at the chosen rate, in integer céntimos.
 * The base is the gross total's net to the cent and the IVA what is left, so
 * net + IVA == gross and the IVA is the rate applied to the base (to the
 * cent), on one line or many. Each line's net is its own to the cent, and
 * the lines add up to the subtotal's net: the discount line is the rest.
 */
class InvoiceBuilder
{
    /**
     * @return array{
     *     lines: list<array{designation: string, quantity: int, unit_gross_c: int, unit_net_c: int, total_net_c: int}>,
     *     iva_rate: float,
     *     subtotal_net_c: int,
     *     discount_net_c: int,
     *     total_net_c: int,
     *     iva_c: int,
     *     total_gross_c: int,
     * }
     */
    public function build(Order $order, float $ivaRate): array
    {
        $order->loadMissing(['course', 'orderModules.module']);

        if ($order->scope === 'modules' && $order->orderModules->isNotEmpty()) {
            $lines = $order->orderModules->map(fn ($orderModule) => [
                // Financials, the extra, has no module number in the course: it is
                // named by its title alone.
                'designation' => $orderModule->module?->isFinancials()
                    ? sprintf(
                        'Curso online — %s — %s (acceso de por vida)',
                        $order->course->localizedTitle('es'),
                        $orderModule->module->localizedTitle('es'),
                    )
                    : sprintf(
                        'Curso online — %s — Módulo %d: %s (acceso de por vida)',
                        $order->course->localizedTitle('es'),
                        $orderModule->module?->number ?? $orderModule->module?->order ?? 0,
                        $orderModule->module?->localizedTitle('es') ?? '',
                    ),
                'unit_gross_c' => (int) $orderModule->unit_price * 100,
            ])->all();
        } else {
            // Full access: the order stores only the final agreed amount —
            // discount_percent holds the volume tier alone, while coupon and
            // campaign reductions are folded into the amount without being
            // stored. Any pre-discount price "reconstructed" from it would be
            // a fabricated figure on a fiscal document, so the invoice simply
            // bills the price actually agreed, with no discount line.
            $lines = [[
                'designation' => sprintf(
                    'Curso online — %s — Acceso completo (acceso de por vida)',
                    $order->course->localizedTitle('es'),
                ),
                'unit_gross_c' => $order->amount * 100,
            ]];
        }

        return $this->retotal($lines, $ivaRate, $order->amount * 100);
    }

    /**
     * The net/IVA breakdown of an invoice's lines and gross total. Corrections of
     * an ALREADY-ISSUED invoice call it with its stored lines: they must never
     * rebuild from the live order — the catalogue may have changed (or a module
     * may have been deleted) since issuance, and the printed designations are
     * part of the legal snapshot.
     *
     * @param  list<array{designation: string, unit_gross_c: int}>  $storedLines
     * @return array{
     *     lines: list<array{designation: string, quantity: int, unit_gross_c: int, unit_net_c: int, total_net_c: int}>,
     *     iva_rate: float,
     *     subtotal_net_c: int,
     *     discount_net_c: int,
     *     total_net_c: int,
     *     iva_c: int,
     *     total_gross_c: int,
     * }
     */
    public function retotal(array $storedLines, float $ivaRate, int $totalGrossC): array
    {
        $storedLines = array_values($storedLines);
        $grossC = array_map(fn (array $line) => (int) $line['unit_gross_c'], $storedLines);
        if ($totalGrossC < 0 || $totalGrossC > array_sum($grossC)) {
            throw new LogicException('An invoice bills between nothing and the sum of its lines.');
        }

        $nets = self::nets($grossC, $ivaRate);
        $lines = array_map(fn (array $line, int $gross, int $net) => [
            'designation' => $line['designation'],
            'quantity' => 1,
            'unit_gross_c' => $gross,
            'unit_net_c' => $net,
            'total_net_c' => $net,
        ], $storedLines, $grossC, $nets);

        $subtotalNetC = array_sum($nets);
        $totalNetC = self::net($totalGrossC, $ivaRate);

        return [
            'lines' => $lines,
            'iva_rate' => $ivaRate,
            'subtotal_net_c' => $subtotalNetC,
            'discount_net_c' => $subtotalNetC - $totalNetC,
            'total_net_c' => $totalNetC,
            'iva_c' => $totalGrossC - $totalNetC,
            'total_gross_c' => $totalGrossC,
        ];
    }

    /**
     * A gross amount's net at the rate, to the nearest cent (half up). In integers: the
     * rate is taken in hundredths of a percent, so no float rounds a cent the wrong way.
     */
    private static function net(int $grossC, float $ivaRate): int
    {
        $divisor = 10000 + (int) round($ivaRate * 100);

        return intdiv(2 * $grossC * 10000 + $divisor, 2 * $divisor);
    }

    /**
     * Each line's net, so that they add up to the net of their sum: every exact net rounded
     * down, then a cent more to the lines whose exact net lost the most (the earlier line
     * first when two lost as much), as many as the sum's net needs.
     *
     * @param  list<int>  $grossC
     * @return list<int>
     */
    private static function nets(array $grossC, float $ivaRate): array
    {
        $divisor = 10000 + (int) round($ivaRate * 100);
        $nets = array_map(fn (int $gross) => intdiv($gross * 10000, $divisor), $grossC);
        $lost = array_map(fn (int $gross) => ($gross * 10000) % $divisor, $grossC);

        arsort($lost);
        $left = self::net(array_sum($grossC), $ivaRate) - array_sum($nets);
        foreach (array_slice(array_keys($lost), 0, $left) as $line) {
            $nets[$line]++;
        }

        return $nets;
    }

    public static function paymentMethodLabel(string $method): string
    {
        return match ($method) {
            'stripe' => 'Tarjeta bancaria (pago online)',
            'manual_transfer' => 'Transferencia bancaria',
            'manual_bizum' => 'Bizum',
            'cash' => 'Efectivo',
            default => $method,
        };
    }
}
