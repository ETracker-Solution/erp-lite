<style>
    table, th, td {
        border: 1px solid black;
        border-collapse: collapse;
    }

    th {
        background-color: #c4c7c7;
        font-size: 11px;
        word-wrap: break-word;
        white-space: normal;
        padding: 4px;
    }

    td {
        font-size: 11px;
        padding: 3px;
    }

    .headers {
        text-align: center
    }

    .signature-section {
        margin-top: 50px;
        display: flex;
        justify-content: space-between;
    }

    .signature-section div {
        text-align: center;
        font-weight: bold;
        width: 32%;
    }

    .pdf-page-break {
        page-break-after: always;
    }
@isset($pages)
    /* Only the landscape PDF receives outlet pages. */
    @page { margin: 7mm 6mm; }
    body { margin: 0; font-family: Helvetica, Arial, sans-serif; color: #000000; font-size: 11.5pt; }
    h1 { margin: 0; font-size: 16pt; color: #000000; }
    .requisition {
        width: 100%;
        border-collapse: collapse;
        table-layout: fixed;
        border: 1px solid #000000;
    }
    .requisition th, .requisition td {
        border: 1px solid #000000;
        font-size: 11pt;
        line-height: 1.25;
        color: #000000;
    }
    .requisition th {
        background: #d9d9d9;
        font-weight: bold;
    }
    .requisition th.col-group {
        width: 10.5%;
        text-align: left;
        vertical-align: bottom;
        padding: 6pt 5pt;
        font-size: 11.5pt;
    }
    .requisition th.col-product {
        width: 19.5%;
        text-align: left;
        vertical-align: bottom;
        padding: 6pt 5pt;
        font-size: 11.5pt;
    }
    .requisition th.v-header {
        height: 132pt;
        vertical-align: top;
        padding: 0;
        position: relative;
        overflow: hidden;
    }
    .requisition th.v-header .v-text {
        position: absolute;
        top: 126pt;
        left: 50%;
        width: 122pt;
        margin-left: -5.5pt;
        transform: rotate(-90deg);
        transform-origin: left top;
        text-align: left;
        white-space: nowrap;
        font-size: 10.5pt;
        font-weight: bold;
        line-height: 1;
    }
    .requisition td {
        padding: 5pt 3pt;
        text-align: center;
    }
    .requisition td:first-child,
    .requisition td:nth-child(2) {
        text-align: left !important;
        padding: 5pt 5pt;
    }
    .requisition td:last-child {
        font-weight: bold;
        background: #f0f0f0;
    }
    hr { border: 0; border-top: 1pt solid #000000; margin: 6pt 0; }
    .signatures { margin-top: 22pt !important; }
    .signatures td { width: 50%; font-size: 11pt; }
@endisset
</style>

@if(\Illuminate\Support\Facades\Route::currentRouteName() == 'today.requisitions.export')
    <table style="width: 100% ; border: unset !important;">
        <tbody>
{{--        @include('common.report_header')--}}
        </tbody>
    </table>
@isset($pages)
        <h1>Today's Requisition ({{ now()->format('d M Y') }})</h1>
@endisset
    <table @isset($pages)class="signatures"@endisset style="margin-top: 70px; width:100%; text-align: center !important;border: unset !important;">
        <tr style="text-align: center !important;border: unset !important;">
            <td style="border: unset !important;"><strong
                    style="border-top: 1px solid black;text-align: end !important;">Prepared
                    By</strong></td>
            <td style="border: unset !important;"><strong
                    style="border-top: 1px solid black;text-align: center !important; ">Production
                    Manager/Staff</strong>
            </td>
        </tr>
    </table>
    <hr>
@endif

@php
    $renderPages = !empty($pages) ? $pages : [[
        'headers' => $headers ?? [],
        'values' => $values ?? [],
    ]];
@endphp

@foreach($renderPages as $page)
    <table @isset($pages)class="requisition"@endisset style="width: 100%">
        <thead>
        <tr>
            @foreach($page['headers'] as $headerIndex => $header)
                @if(isset($pages))
                    @if($headerIndex === 0)
                        <th class="col-group">{{ $header }}</th>
                    @elseif($headerIndex === 1)
                        <th class="col-product">{{ $header }}</th>
                    @else
                        <th class="v-header"><span class="v-text">{{ $header }}</span></th>
                    @endif
                @else
                    <th>{{ $header }}</th>
                @endif
            @endforeach
        </tr>
        </thead>
        <tbody>
        @foreach($page['values'] as $value)
            <tr>
                @foreach(array_keys($value) as $mainKey)
                    @if(!is_array($value[$mainKey]))
                        <td style="text-align: center">{{ $value[$mainKey] }}</td>
                    @else
                        @foreach($value[$mainKey] as $item)
                            <td style="text-align: center">{{ $item }}</td>
                        @endforeach
                    @endif
                @endforeach
            </tr>
        @endforeach
        </tbody>
    </table>
    @if(!$loop->last)
        <div class="pdf-page-break"></div>
    @endif
@endforeach
