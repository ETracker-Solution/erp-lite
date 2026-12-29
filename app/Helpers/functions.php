<?php

use App\Models\Outlet;
use App\Models\Sale;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Http\UploadedFile;

function getTimeByFormat($time, $format = 'g:i:s A')
{
    if (!$time) {
        return '-';
    }
    return Carbon::parse($time)->format($format);
}


//function successRedirect($message, $route){
//    Toastr::success($message);
//    return redirect()->route($route);
//}
//
//function failureRedirect($message, $route){
//    Toastr::error($message);
//    return redirect()->route($route);
//}
//
function showStatus($status)
{
    switch ($status) {
        case 'adjusted':
        case 'draft':
            return '<span class="badge badge-primary">' . ucfirst($status) . '</span>';
        case 'assigned':
        case 'approved':
            return '<span class="badge badge-info">' . ucfirst($status) . '</span>';
        case 'accepted':
        case 'active':
        case 'delivered':
        case 'completed':
        case 'received':
        case 'final':
            return '<span class="badge badge-success">' . ucfirst($status) . '</span>';
        case 'return':
        case 'inactive':
        case 'returned':
        case 'rejected':
            return '<span class="badge badge-danger">' . ucfirst($status) . '</span>';
        case 'cancelled':
            return '<span class="badge badge-glow badge-danger">' . ucfirst($status) . '</span>';
        case 'pending':
            return '<span class="badge badge-warning">Pending</span>';
        case 'hold':
            return '<span class="badge badge-light-warning">Hold</span>';
        case 'enable':
            return '<span class="badge badge-glow badge-success">Enable</span>';
        case 'disable':
            return '<span class="badge badge-glow badge-warning">Disable</span>';
        case 'transit':
            return '<span class="badge badge-glow badge-info">Transit</span>';
        case 'partial':
            return '<span class="badge badge-pill badge-glow badge-primary">Partial Collection</span>';
        case 'wait_for_pickup':
            return '<span class="badge badge-pill badge-glow badge-warning">Wait for Pickup</span>';
        case 'decrease':
            return '<span class="badge badge-danger">Decrease</span>';
        case 'increase':
            return '<span class="badge badge-success">Increase</span>';
        case 'ready_to_delivery':
            return '<span class="badge badge-dark">' . ucwords(str_replace('_', ' ', $status)) . '</span>';
        default:
            return $status
                ? '<span class="badge badge-secondary">' . ucwords(str_replace('_', ' ', (string) $status)) . '</span>'
                : '<span class="badge badge-secondary">—</span>';
    }
}

function getDatesArrayFromDateRange(string $date_range)
{
    $date_range = trim($date_range);
    foreach ([' to ', ' - ', ' – ', ' — '] as $separator) {
        if (str_contains($date_range, $separator)) {
            $parts = array_map('trim', explode($separator, $date_range, 2));

            return [$parts[0] ?? $date_range, $parts[1] ?? $parts[0] ?? $date_range];
        }
    }

    return [$date_range, $date_range];
}

function searchColumnByDateRange($object, string $column_name = 'created_at', $date_range = null)
{
    $date_range = $date_range ?? request()->date_range;
    return $object->whereBetween(DB::raw('date(' . $column_name . ')'), getDatesArrayFromDateRange($date_range));
}

function totalPreOrder($product_id)
{

    $totalQty = DB::table('pre_order_items')
        ->where('product_id', $product_id)
        ->groupBy('product_id')
        ->sum('quantity');
    return $totalQty;
}

function getDue($merchant_id)
{
    $dueList = DB::table('collections')
        ->where('merchant_id', $merchant_id)
        ->orderBy('id', 'desc')
        ->sum('net_payable');
    return $dueList;
}


function getNextId($model)
{
    $item = $model::latest('uid')->first();
    return $item ? (int)$item->uid + 1 : 1;
}

/**
 * Next voucher UID like PREFIX:MM-YYYY-#### (e.g. PV:08-2026-0001).
 *
 * @param  class-string<\Illuminate\Database\Eloquent\Model>  $modelClass
 */
function nextVoucherUid(string $modelClass, string $prefix, ?\DateTimeInterface $date = null): string
{
    $date = $date
        ? \Carbon\Carbon::instance(\DateTimeImmutable::createFromInterface($date))
        : now();
    $monthPrefix = sprintf('%s:%s-%s-', $prefix, $date->format('m'), $date->format('Y'));

    $latest = $modelClass::query()
        ->where('uid', 'like', $monthPrefix . '%')
        ->orderByDesc('id')
        ->value('uid');

    $seq = 1;
    if ($latest && preg_match('/(\d+)$/', $latest, $matches)) {
        $seq = ((int) $matches[1]) + 1;
    }

    return $monthPrefix . str_pad((string) $seq, 4, '0', STR_PAD_LEFT);
}

function amountInWords(float $amount): string
{
    if (!class_exists(\NumberFormatter::class)) {
        return number_format($amount, 2) . ' Only';
    }

    $formatter = new \NumberFormatter('en', \NumberFormatter::SPELLOUT);
    $taka = (int) floor($amount);
    $paisa = (int) round(($amount - $taka) * 100);

    $words = ucwords($formatter->format($taka)) . ' Taka';
    if ($paisa > 0) {
        $words .= ' and ' . ucwords($formatter->format($paisa)) . ' Paisa';
    }

    return $words . ' Only';
}

function getAllPermissions()
{
    return \Spatie\Permission\Models\Permission::pluck('name');
}

function getSettingValue($key, $default = null)
{
    static $memo = [];
    if (array_key_exists($key, $memo)) {
        return $memo[$key] ?? $default;
    }

    try {
        $memo[$key] = Cache::remember('system_config_' . $key, 86400, function () use ($key) {
            return \App\Models\SystemConfig::where('key', $key)->value('value');
        });
    } catch (\Throwable $e) {
        $memo[$key] = null;
    }

    return $memo[$key] ?? $default;
}

function lineDiscountAmount($amount, $discountType, $discountValue): float
{
    if ($discountType == 'p') {
        return ((float) $amount * (float) $discountValue) / 100;
    }
    if ($discountType == 'f') {
        return (float) $discountValue;
    }
    return 0;
}

function storeValue($key, $value)
{
    $exists = \App\Models\SystemConfig::where('key', $key)->first();
    if ($exists) {
        $exists->update([
            'value' => $value
        ]);
    } else {
        \App\Models\SystemConfig::create([
            'key' => $key,
            'value' => $value ?? '',
        ]);
    }
    Cache::forget('system_config_' . $key);
}

function getFileNameAfterImageUpload(UploadedFile $image)
{
    $filename = null;
    $filename = date('Ymdmhs') . uniqid() . '.' . $image->getClientOriginalExtension();
    $image->move(public_path('/upload'), $filename);
    return $filename;
}

function getRequisitionQtyByProduct($product_id, $outlet_id)
{
    $req = \App\Models\Requisition::with('items')->where('date', date('Y-m-d'))->where('to_factory_id', auth('web')->user()->employee->factory_id)
        ->where(['outlet_id' => $outlet_id])->first();
    if ($req) {
        return $req->items()->where('coi_id', $product_id)->sum('quantity');
    }
    return 0;
}

function getStoreDocId($store_id)
{
    return \App\Models\Store::where(['id' => $store_id])->first()->doc_id;
}

function generateInvoiceCode($store_id)
{
    $outlet = Outlet::find($store_id);
    $outlet_name = str_replace(',', ' ', trim($outlet->name));
    $words = strtoupper($outlet_name);
    $acronym = "";

    $acronym .= mb_substr($words, 0, 3) . mb_substr($words, -1);

    $nameWithDate = $acronym . date('ym');
    $lastCode = Sale::where('invoice_number', 'like', '%' . $nameWithDate . '%')->orderBy('invoice_number', 'DESC')->first();
    if ($lastCode) {
        $last3Digits = (int)(substr($lastCode->invoice_number, -3)) + 1;
    } else {
        $last3Digits = 001;
    }
    $code = $acronym . date('ym') . str_pad($last3Digits, 3, 0, STR_PAD_LEFT);

    if (Sale::where('invoice_number', $code)->exists()) {
        generateInvoiceCode($outlet_name);
    }
    return $code;
}

function generateUniqueUUID($outlet_or_factory_id, $model, $column_name, $is_factory = false, $is_headOffice = false, bool $releaseOnRollback = false)
{
    if (!$is_headOffice) {
        $outlet = $is_factory ? \App\Models\Factory::find($outlet_or_factory_id) : Outlet::find($outlet_or_factory_id);
        $outlet_name = str_replace(',', ' ', trim($outlet->name));
    } else {
        $outlet_name = 'HO';
    }

    $words = strtoupper($outlet_name);
    $acronym = "";

    $length = 4;

    $acronym .= mb_substr($words, 0, $length) . mb_substr($words, -1);

    if (!$is_factory && !$is_headOffice) {
        $acronym = $outlet->name;
        if (!str_ends_with($acronym, '-')) {
            $acronym = $acronym . '-';
        }
    }
    if ($is_factory) {
        $acronym = 'CT-F-';

    }

    $nameWithDate = $acronym . date('ym');
    if (!preg_match('/^[A-Za-z0-9_]+$/', (string) $column_name)) {
        throw new InvalidArgumentException('Invalid document number column.');
    }

    // Named lock (not row lock): works even when this outlet/month has no rows yet.
    // Held until the surrounding DB transaction commits so the sale insert is visible
    // before the next checkout reads the max suffix.
    $lockName = substr('dn_' . md5($model . '|' . $column_name . '|' . $nameWithDate), 0, 64);
    $gotLock = (int) (DB::selectOne('SELECT GET_LOCK(?, 8) AS got', [$lockName])->got ?? 0);
    if ($gotLock !== 1) {
        throw new RuntimeException('Could not generate document number. Please retry.');
    }

    $releaseLock = static function () use ($lockName) {
        DB::selectOne('SELECT RELEASE_LOCK(?) AS got', [$lockName]);
    };

    try {
        $seqStart = strlen($nameWithDate) + 1;
        $lastCode = $model::query()
            ->where($column_name, 'like', $nameWithDate . '%')
            ->orderByRaw("CAST(SUBSTRING(`{$column_name}`, {$seqStart}) AS UNSIGNED) DESC")
            ->value($column_name);

        $next = 1;
        if ($lastCode) {
            $next = ((int) substr((string) $lastCode, strlen($nameWithDate))) + 1;
        }
        // Truncated VARCHAR(20) values (e.g. CT-Bashundhara-26089) parse as suffix 9.
        // If many rows share that stub, keep counting past the real invoice volume.
        $rowCount = $model::query()->where($column_name, 'like', $nameWithDate . '%')->count();
        $next = max($next, $rowCount + 1);

        $code = $nameWithDate . str_pad((string) $next, $length, '0', STR_PAD_LEFT);

        $attempts = 0;
        while ($model::where($column_name, $code)->exists() && $attempts < 20) {
            $next++;
            $code = $nameWithDate . str_pad((string) $next, $length, '0', STR_PAD_LEFT);
            $attempts++;
        }

        if (DB::transactionLevel() > 0) {
            DB::afterCommit($releaseLock);
            // A losing POS retry rolls back its insert. MySQL named locks survive rollback.
            if ($releaseOnRollback && method_exists(DB::connection(), 'afterRollBack')) {
                DB::afterRollBack($releaseLock);
            }
        } else {
            $releaseLock();
        }

        return $code;
    } catch (\Throwable $e) {
        $releaseLock();
        throw $e;
    }
}

function getRequisitionQty($requisition_id, $product_id)
{
    $requisition = \App\Models\Requisition::find($requisition_id);
    $found = $requisition->items()->where('coi_id', $product_id)->first();
    if ($found) {
        return $found->quantity;
    } else {
        return 0;
    }
}

function getReturnedQty($sale_return_id, $coi_id)
{
    $sale_return = \App\Models\SalesReturn::find($sale_return_id);
    $found = $sale_return->items()->where('coi_id', $coi_id)->first();
    if ($found) {
        return $found->quantity;
    } else {
        return 0;
    }
}


function sanitizeReportDate($date)
{
    try {
        return Carbon::parse($date)->format('Y-m-d');
    } catch (\Throwable $e) {
        return Carbon::now()->format('Y-m-d');
    }
}

function sanitizeReportAccountType($ac_type)
{
    return $ac_type === 'RM' ? 'RM' : 'FG';
}

function clampReportDateRange($from_date, $to_date, $maxDays = 366)
{
    $from = Carbon::parse($from_date)->startOfDay();
    $to = Carbon::parse($to_date)->startOfDay();
    if ($to->lt($from)) {
        $to = $from->copy();
    }
    if ($from->diffInDays($to) > $maxDays) {
        $from = $to->copy()->subDays($maxDays);
    }
    return [$from->format('Y-m-d'), $to->format('Y-m-d')];
}

function get_all_groups_report($date, $ac_type)
{
    $date = sanitizeReportDate($date);
    $ac_type = sanitizeReportAccountType($ac_type);

    // Pre-aggregate transactions by item, then roll up to groups (uses date index better).
    return "SELECT
        CIP.name AS `Group Name`,
        FORMAT(SUM(bal.qty), 0) AS `Balance Qty`,
        FORMAT(SUM(bal.amt), 0) AS `Value`
    FROM (
        SELECT
            IT.coi_id,
            SUM(IT.quantity * IT.type) AS qty,
            SUM(IT.amount) AS amt
        FROM inventory_transactions IT
        WHERE IT.date <= '{$date}'
        GROUP BY IT.coi_id
    ) bal
    INNER JOIN chart_of_inventories CI
        ON CI.id = bal.coi_id
        AND CI.rootAccountType = '{$ac_type}'
        AND CI.type = 'item'
    INNER JOIN chart_of_inventories CIP ON CIP.id = CI.parent_id
    GROUP BY CIP.id, CIP.name
    ORDER BY CIP.name";
}

function get_all_items_by_group($group_id, $date, $ac_type)
{
    $group_id = (int) $group_id;
    $date = sanitizeReportDate($date);
    $ac_type = sanitizeReportAccountType($ac_type);
    return "SELECT
    `Item ID`,
    `Item Name`,
    `Balance Qty`,
    `Rate`,
    `Value`
FROM (
    SELECT
        IF(Group_Name = @prev_group, '', IFNULL(Group_Name, '')) AS `Group Name`,
        IF(Subgroup_ID IS NULL, '', IFNULL(Subgroup_ID, '')) AS `Item ID`,
        IF(Subgroup_ID IS NULL, '', IFNULL(Subgroup_Name, '')) AS `Item Name`,
        `Balance Qty`,
        IF(Subgroup_ID IS NULL, '', IFNULL(
        CASE
    WHEN '{$ac_type}' = 'RM' THEN IF(`AllQ` = 0, NULL, FORMAT(`AllA` / `AllQ`, 0))
    ELSE FORMAT(ORate, 0)
    END
        , ''))  AS `Rate`,
         CASE WHEN '{$ac_type}' = 'RM' THEN FORMAT(`Value`, 0) ELSE FORMAT((`Balance Qty` * ORate), 0) END AS `Value`,
        @prev_group := Group_Name
    FROM (
        SELECT
            IF(CIP.name IS NULL, 'Total', CIP.name) AS Group_Name,
            CI.id AS Subgroup_ID,
            CI.name AS Subgroup_Name,
            SUM(bal.qty) AS `Balance Qty`,
            SUM(bal.in_qty) AS `AllQ`,
            SUM(bal.in_amt) AS `AllA`,
            CI.price AS ORate,
            SUM(bal.amt) AS `Value`
        FROM (
            SELECT
                IT.coi_id,
                SUM(IT.quantity * IT.type) AS qty,
                SUM(CASE WHEN IT.type = 1 THEN IT.quantity ELSE 0 END) AS in_qty,
                SUM(CASE WHEN IT.type = 1 THEN IT.amount ELSE 0 END) AS in_amt,
                SUM(IT.amount) AS amt
            FROM inventory_transactions IT
            WHERE IT.date <= '{$date}'
            GROUP BY IT.coi_id
        ) bal
        INNER JOIN chart_of_inventories CI
            ON CI.id = bal.coi_id
            AND CI.rootAccountType = '{$ac_type}'
            AND CI.type = 'item'
            AND CI.parent_id = {$group_id}
        INNER JOIN chart_of_inventories CIP ON CIP.id = CI.parent_id
        GROUP BY CI.id WITH ROLLUP
    ) AS subquery,
    (SELECT @prev_group := NULL) AS prev
) AS result";
}

function get_all_items($date, $ac_type)
{
    $date = sanitizeReportDate($date);
    $ac_type = sanitizeReportAccountType($ac_type);
    return "SELECT
    `Group Name`,
    `Item ID`,
    `Item Name`,
    `Balance Qty`,
    `Rate`,
    `Value`
FROM (
    SELECT
        IF(Group_Name = @prev_group, '', IFNULL(Group_Name, '')) AS `Group Name`,
        IF(Subgroup_ID IS NULL, IF(@is_last_row = 1, 'Grand Total', 'Total'), IFNULL(Subgroup_ID, '')) AS `Item ID`,
        IF(Subgroup_ID IS NULL, '', IFNULL(Subgroup_Name, '')) AS `Item Name`,
        `Balance Qty`,
        IF(Subgroup_ID IS NULL, '', IFNULL(
        CASE
    WHEN '{$ac_type}' = 'RM' THEN IF(`AllQ` = 0, NULL, FORMAT(`AllA` / `AllQ`, 0))
    ELSE FORMAT(ORate, 0)
    END
        , ''))  AS `Rate`,
        CASE WHEN '{$ac_type}' = 'RM' THEN FORMAT(`Value`, 0) ELSE FORMAT((`Balance Qty` * ORate), 0) END AS `Value`,
        @prev_group := Group_Name,
        @is_last_row := CASE
            WHEN Subgroup_ID IS NULL THEN 1
            ELSE 0
        END
    FROM (
        SELECT
            IF(CIP.name IS NULL, 'Total', CIP.name) AS Group_Name,
            CI.id AS Subgroup_ID,
            CI.name AS Subgroup_Name,
            SUM(bal.qty) AS `Balance Qty`,
            SUM(bal.in_qty) AS `AllQ`,
            SUM(bal.in_amt) AS `AllA`,
            CI.price AS ORate,
            SUM(bal.amt) AS `Value`
        FROM (
            SELECT
                IT.coi_id,
                SUM(IT.quantity * IT.type) AS qty,
                SUM(CASE WHEN IT.type = 1 THEN IT.quantity ELSE 0 END) AS in_qty,
                SUM(CASE WHEN IT.type = 1 THEN IT.amount ELSE 0 END) AS in_amt,
                SUM(IT.amount) AS amt
            FROM inventory_transactions IT
            WHERE IT.date <= '{$date}'
            GROUP BY IT.coi_id
        ) bal
        INNER JOIN chart_of_inventories CI
            ON CI.id = bal.coi_id
            AND CI.rootAccountType = '{$ac_type}'
            AND CI.type = 'item'
        INNER JOIN chart_of_inventories CIP ON CIP.id = CI.parent_id
        GROUP BY CIP.id, CI.id WITH ROLLUP
    ) AS subquery,
    (SELECT @prev_group := NULL, @is_last_row := 0) AS prev
) AS result";
}

function get_all_stores($date, $ac_type)
{
    $date = sanitizeReportDate($date);
    $ac_type = sanitizeReportAccountType($ac_type);

    // Store summary only. Single pass + UNION total (no ROLLUP/ORDER BY conflict).
    return "SELECT
        report.`Store Name`,
        report.`Balance Qty`,
        report.`Value`
    FROM (
        SELECT
            ST.name AS `Store Name`,
            FORMAT(SUM(bal.qty), 0) AS `Balance Qty`,
            FORMAT(
                SUM(bal.qty) * (
                    SUM(bal.in_amt) / NULLIF(SUM(bal.in_qty), 0)
                ),
                0
            ) AS `Value`,
            0 AS is_total,
            ST.name AS sort_name
        FROM (
            SELECT
                IT.store_id,
                IT.coi_id,
                SUM(IT.quantity * IT.type) AS qty,
                SUM(CASE WHEN IT.type = 1 THEN IT.quantity ELSE 0 END) AS in_qty,
                SUM(CASE WHEN IT.type = 1 THEN IT.amount ELSE 0 END) AS in_amt
            FROM inventory_transactions IT
            WHERE IT.date <= '{$date}'
            GROUP BY IT.store_id, IT.coi_id
        ) bal
        INNER JOIN chart_of_inventories CI
            ON CI.id = bal.coi_id
            AND CI.rootAccountType = '{$ac_type}'
            AND CI.type = 'item'
        LEFT JOIN stores ST ON ST.id = bal.store_id
        GROUP BY bal.store_id, ST.name

        UNION ALL

        SELECT
            'Total' AS `Store Name`,
            FORMAT(SUM(bal.qty), 0) AS `Balance Qty`,
            FORMAT(
                SUM(bal.qty) * (
                    SUM(bal.in_amt) / NULLIF(SUM(bal.in_qty), 0)
                ),
                0
            ) AS `Value`,
            1 AS is_total,
            NULL AS sort_name
        FROM (
            SELECT
                IT.store_id,
                IT.coi_id,
                SUM(IT.quantity * IT.type) AS qty,
                SUM(CASE WHEN IT.type = 1 THEN IT.quantity ELSE 0 END) AS in_qty,
                SUM(CASE WHEN IT.type = 1 THEN IT.amount ELSE 0 END) AS in_amt
            FROM inventory_transactions IT
            WHERE IT.date <= '{$date}'
            GROUP BY IT.store_id, IT.coi_id
        ) bal
        INNER JOIN chart_of_inventories CI
            ON CI.id = bal.coi_id
            AND CI.rootAccountType = '{$ac_type}'
            AND CI.type = 'item'
    ) report
    ORDER BY report.is_total, report.sort_name";
}

function all_store_fg_report_query($date){
    return "
   select
	s.name as 'STORE NAME',
	SUM(it.quantity * it.`type`) as 'Balance QTY',
	FORMAT(SUM(it.quantity * it.type) * (SUM(CASE WHEN it.type = 1 THEN it.amount ELSE 0 END)/ SUM(CASE WHEN it.type = 1 THEN it.quantity ELSE 0 END)), 0) AS `Value`
from
	inventory_transactions it
join chart_of_inventories coi
on
	coi.id = it.coi_id
left join stores s
on
	s.id = it.store_id
WHERE
	it.date <= '$date'
	AND coi.rootAccountType = 'FG'
group by
	s.id
UNION ALL
select
	'TOTAL' as 'STORE NAME',
	SUM(it.quantity * it.`type`) as 'Balance QTY',
	FORMAT(SUM(it.quantity * it.type) * (SUM(CASE WHEN it.type = 1 THEN it.amount ELSE 0 END)/ SUM(CASE WHEN it.type = 1 THEN it.quantity ELSE 0 END)), 0) AS `Value`
from
	inventory_transactions it
join chart_of_inventories coi
on
	coi.id = it.coi_id
WHERE
	it.date <= '$date'
	AND coi.rootAccountType = 'FG'
    ";
}

function get_all_items_by_store($store_id, $date, $ac_type, $group_id = null, $item_id = null)
{
    $store_id = (int) $store_id;
    $date = sanitizeReportDate($date);
    $ac_type = sanitizeReportAccountType($ac_type);
    if ($ac_type == 'FG') {
        return get_all_items_by_fg_store($store_id, $date);
    }

    $groupFilter = '';
    if ($group_id) {
        $groupFilter = ' AND CI.parent_id = ' . (int) $group_id;
    }
    $itemFilter = '';
    if ($item_id) {
        $itemFilter = ' AND CI.id = ' . (int) $item_id;
    }

    return "SELECT
    `Group Name`,
    `Item ID`,
    `Item Name`,
    `Balance Qty`,
    `Rate`,
    `Value`
FROM (
    SELECT
        IF(Group_Name = @prev_group, '', IFNULL(Group_Name, '')) AS `Group Name`,
        IF(Subgroup_ID IS NULL, IF(@is_last_row = 1, 'Grand Total', 'Total'), IFNULL(Subgroup_ID, '')) AS `Item ID`,
        IF(Subgroup_ID IS NULL, '', IFNULL(Subgroup_Name, '')) AS `Item Name`,
        `Balance Qty`,
        IF(Subgroup_ID IS NULL, '', IFNULL(
        CASE
    WHEN '{$ac_type}' = 'RM' THEN IF(`AllQ` = 0, NULL, FORMAT(`AllA` / `AllQ`, 0))
    ELSE FORMAT(ORate, 0)
    END
        , ''))  AS `Rate`,
      IF(Subgroup_ID IS NULL, '', IFNULL(
        CASE
    WHEN '{$ac_type}' = 'RM' THEN FORMAT(`Value`, 0)
    ELSE FORMAT((ORate * `Balance Qty`), 0)
    END
        , ''))  AS `Value`,
        @prev_group := Group_Name,
        @is_last_row := CASE
            WHEN Subgroup_ID IS NULL THEN 1
            ELSE 0
        END
    FROM (
        SELECT
            IF(CIP.name IS NULL, 'Total', CIP.name) AS Group_Name,
            CI.id AS Subgroup_ID,
            CI.name AS Subgroup_Name,
            SUM(bal.qty) AS `Balance Qty`,
            SUM(bal.in_qty) AS `AllQ`,
            SUM(bal.in_amt) AS `AllA`,
            CI.price AS ORate,
            SUM(bal.qty) * (SUM(bal.in_amt) / NULLIF(SUM(bal.in_qty), 0)) AS `Value`
        FROM (
            SELECT
                IT.coi_id,
                SUM(IT.quantity * IT.type) AS qty,
                SUM(CASE WHEN IT.type = 1 THEN IT.quantity ELSE 0 END) AS in_qty,
                SUM(CASE WHEN IT.type = 1 THEN IT.amount ELSE 0 END) AS in_amt
            FROM inventory_transactions IT
            WHERE IT.store_id = {$store_id}
              AND IT.date <= '{$date}'
            GROUP BY IT.coi_id
        ) bal
        INNER JOIN chart_of_inventories CI
            ON CI.id = bal.coi_id
            AND CI.rootAccountType = '{$ac_type}'
            AND CI.type = 'item'
            {$groupFilter}
            {$itemFilter}
        INNER JOIN chart_of_inventories CIP ON CIP.id = CI.parent_id
        GROUP BY CIP.id, CI.id WITH ROLLUP
    ) AS subquery,
    (SELECT @prev_group := NULL, @is_last_row := 0) AS prev
) AS result";
}


function get_all_items_by_fg_store($store_id, $date)
{
    $store_id = (int) $store_id;
    $date = sanitizeReportDate($date);
    return "WITH TransitStockRequisition AS (
    SELECT
        rdi.coi_id,
        SUM(rdi.quantity) AS transit_stock
    FROM
        requisition_delivery_items rdi
    JOIN
        requisition_deliveries rd ON rd.id = rdi.requisition_delivery_id
    WHERE
        rd.status = 'completed'
        AND rd.type = 'FG'
        AND rd.from_store_id = '$store_id'
    GROUP BY
        rdi.coi_id
),
TransitStockInventory AS (
    SELECT
        iti.coi_id,
        SUM(iti.quantity) AS transit_stock
    FROM
        inventory_transfer_items iti
    JOIN
        inventory_transfers it ON it.id = iti.inventory_transfer_id
    WHERE
        it.status = 'pending'
        AND it.type = 'FG'
         AND it.from_store_id = '$store_id'
    GROUP BY
        iti.coi_id
),
TransitStockPreOrder AS (
    SELECT
        poi.coi_id,
        SUM(poi.quantity) AS transit_stock
    FROM
        pre_order_items poi
    JOIN
        pre_orders po ON po.id = poi.pre_order_id
    WHERE
        po.status = 'delivered'
         AND po.factory_delivery_store_id = '$store_id'
    GROUP BY
        poi.coi_id
),
CombinedTransitStock AS (
    SELECT
        coi_id,
        SUM(transit_stock) AS total_transit_stock
    FROM (
        SELECT * FROM TransitStockRequisition
        UNION ALL
        SELECT * FROM TransitStockInventory
        UNION ALL
        SELECT * FROM TransitStockPreOrder
    ) AS combined
    GROUP BY
        coi_id
)
SELECT
    `Group Name`,
    `Item ID`,
    `Item Name`,
    `Balance Qty`,
    IFNULL(ts.total_transit_stock, 0) AS `Transit Stock`,
    `Rate`,
    `Value`
FROM (
    SELECT
        IF(Store_Name = @prev_store, '', IFNULL(Store_Name, '')) AS `Store Name`,
        IF(Group_Name = @prev_group, '', IFNULL(Group_Name, '')) AS `Group Name`,
        IF(Subgroup_ID IS NULL, IF(@is_last_row = 1, 'Grand Total', 'Total'), IFNULL(Subgroup_ID, '')) AS `Item ID`,
        IF(Subgroup_ID IS NULL, '', IFNULL(Subgroup_Name, '')) AS `Item Name`,
        `Balance Qty`,
        IF(Subgroup_ID IS NULL, '', IFNULL(
            CASE
                WHEN 'FG' = 'RM' THEN IF(`AllQ` = 0, NULL, FORMAT(`AllA` / `AllQ`, 0))
                ELSE FORMAT(ORate, 0)
            END,
        '')) AS `Rate`,
        IF(Subgroup_ID IS NULL, '', IFNULL(
            CASE
                WHEN 'FG' = 'RM' THEN FORMAT(`Value`, 0)
                ELSE FORMAT((ORate * `Balance Qty`), 0)
            END,
        '')) AS `Value`,
        @prev_group := Group_Name,
        @prev_store := Store_Name,
        @total_a := @total_a + `Value`,
        @is_last_row := CASE
            WHEN Subgroup_ID IS NULL THEN 1
            ELSE 0
        END
    FROM (
        SELECT
            ST.id AS Store_ID,
            ST.name AS Store_Name,
            IF(CIP.name IS NULL, 'Total', CIP.name) AS Group_Name,
            CI.id AS Subgroup_ID,
            CI.name AS Subgroup_Name,
            SUM(IT.quantity * IT.type) AS `Balance Qty`,
            SUM(CASE WHEN IT.type = 1 THEN IT.quantity ELSE 0 END) AS `AllQ`,
            SUM(CASE WHEN IT.type = 1 THEN IT.amount ELSE 0 END) AS `AllA`,
            CI.price AS ORate,
            SUM(IT.quantity * IT.type) * (
                SUM(CASE WHEN IT.type = 1 THEN IT.amount ELSE 0 END) /
                SUM(CASE WHEN IT.type = 1 THEN IT.quantity ELSE 0 END)
            ) AS `Value`
        FROM
            inventory_transactions IT
        JOIN
            chart_of_inventories CI ON CI.id = IT.coi_id
        JOIN
            chart_of_inventories CIP ON CIP.id = CI.parent_id
        LEFT JOIN
            stores ST ON ST.id = IT.store_id
        WHERE
            IT.store_id = '$store_id'
            AND IT.date <= '$date'
            AND CI.rootAccountType = 'FG'
            AND CI.type = 'item'
        GROUP BY
            CIP.id, CI.id WITH ROLLUP
    ) AS subquery
) AS result
LEFT JOIN
    CombinedTransitStock ts ON ts.coi_id = result.`Item ID`;
";
}

function testFGreport($store_id, $date)
{
    return DB::select(get_all_items_by_fg_store($store_id, $date));
}

// function extracode()
// {
//     CASE
//     WHEN '$ac_type' = 'RM' THEN FORMAT((IT.amount / SUM(IT.quantity * IT.type)), 0)
//     ELSE FORMAT(rate,0)
//     END AS RATE,
// }

function showUserInfo($user){
    return $user->name . ' (' . $user->email . ') ';
}

function get_store_item_details($store_id, $item_id, $date)
{
    return "
    select ITT.date as DATE,
     (ITT.type * ITT.quantity) as QUANTITY,
     ITT.store_id as STORE_ID,
     ITT.coi_id as ITEM_ID,
CASE
	WHEN ITT.doc_type = 'FGP' THEN 'PRODUCTION'
    WHEN ITT.doc_type = 'FGOB' THEN 'OPENING BALANCE'
    WHEN ITT.doc_type = 'FGRD' THEN 'REQUISITION DELIVERY'
    WHEN ITT.doc_type = 'POS' THEN 'SALES'
    WHEN ITT.doc_type = 'FGIA' THEN 'INCREMENT/WASTAGE'
    ELSE ITT.doc_type
    END as ACTION
from inventory_transactions  ITT
where ITT.coi_id = $item_id AND ITT.store_id = $store_id
UNION ALL
SELECT
    'TOTAL' AS DATE,
    SUM(ITT.type * ITT.quantity) AS QUANTITY,
    $store_id as STORE_ID,
    $item_id as ITEM_ID,
    'SUM OF ALL TRANSACTION' AS ACTION
FROM inventory_transactions ITT
WHERE ITT.coi_id = $item_id AND ITT.store_id = $store_id group by ITT.coi_id
    ";
}


/**
 * Build a parent/child tree from a flat collection using one in-memory pass.
 * Avoids N+1 recursive relation loading for chart trees.
 */
function nestByParentId($items, string $relation = 'children', $rootParentId = null)
{
    $items = collect($items);
    $grouped = $items->groupBy(function ($item) {
        return $item->parent_id ?? 'root';
    });

    $build = function ($parentKey) use (&$build, $grouped, $relation) {
        return collect($grouped->get($parentKey, []))
            ->values()
            ->map(function ($item) use (&$build, $relation) {
                $item->setRelation($relation, $build($item->id));
                return $item;
            });
    };

    return $build($rootParentId ?? 'root');
}
