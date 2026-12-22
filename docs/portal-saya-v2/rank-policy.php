<?php
declare(strict_types=1);

namespace DLaris\RankPolicy;

use DomainException;

function quote(string $rank, int $quantity, string $path, int $openingUnits, bool $pending): int
{
    $unit = match ($rank) {'agent'=>11000, 'leader'=>9000, 'stokis'=>8500, default=>throw new DomainException('Pangkat tidak sah.')};
    if ($quantity < 1 || $quantity > 400 || !in_array($path, ['biasa', 'terus-leader', 'terus-stokis'], true)) {
        throw new DomainException('Kuantiti atau laluan tidak sah.');
    }
    if (($path === 'terus-leader' && ($rank !== 'agent' || $quantity !== 20 || $pending))
        || ($path === 'terus-stokis' && ($rank === 'stokis' || $quantity !== 118 || $pending))
        || ($path === 'biasa' && $rank === 'agent' && $openingUnits === 0 && $quantity < 2)) {
        throw new DomainException('Pesanan tidak memenuhi syarat laluan dipilih.');
    }
    return $quantity * $unit;
}

/**
 * Apply exactly once within the inventory transaction. Inputs are server-side
 * order snapshots, never request fields. The caller supplies only eligible
 * paid, dispatched and non-void orders; uncertain adjustments go to HQ review.
 * Receipts are not written here. Rows spanning a promotion do not carry over
 * to the next tier. Stale ordinary rows are flagged, not guessed.
 */
function applyDispatch(array $member, array $order): array
{
    if (!$order['paid'] || !$order['dispatched']) return $member;
    $id = $order['id'];
    if (isset($member['applied'][$id])) return $member;
    if ($order['qty'] < 1 || $order['qty'] > 400 || !in_array($order['path'], ['biasa','terus-leader','terus-stokis'], true)) {
        throw new DomainException('Rekod pesanan tidak sah.');
    }
    if ($member['pending'] || $member['rank'] !== $order['rankAtPurchase']) {
        if ($order['rankAtPurchase'] !== 'stokis') $member['review'][$id] = true;
    } elseif ($order['path'] === 'terus-stokis' && $order['qty'] === 118 && $member['rank'] !== 'stokis') {
        $member['pending'] = true;
    } elseif ($order['path'] === 'terus-leader' && $order['qty'] === 20 && $member['rank'] === 'agent') {
        $member['rank'] = 'leader';
        $member['agentUnits'] = 20;
        $member['openingUnits'] = 2;
    } elseif ($order['path'] === 'biasa' && $member['rank'] === 'agent') {
        $opening = min(max(0, 2 - $member['openingUnits']), $order['qty']);
        $member['openingUnits'] += $opening;
        $member['agentUnits'] = min(20, $member['agentUnits'] + $order['qty'] - $opening);
        if ($member['agentUnits'] === 20) $member['rank'] = 'leader';
    } elseif ($order['path'] === 'biasa' && $member['rank'] === 'leader') {
        $member['leaderUnits'] = min(118, $member['leaderUnits'] + $order['qty']);
        if ($member['leaderUnits'] === 118) $member['pending'] = true;
    } elseif ($order['path'] !== 'biasa') {
        throw new DomainException('Rekod laluan terus tidak sah.');
    }
    $member['applied'][$id] = true;
    return $member;
}

function approveStockist(array $member, string $actorRole): array
{
    if ($actorRole !== 'rumah' || !$member['pending'] || $member['rank'] === 'stokis') {
        throw new DomainException('Kelulusan Stokis memerlukan akaun HQ dan permohonan aktif.');
    }
    $member['rank'] = 'stokis';
    $member['pending'] = false;
    return $member;
}
