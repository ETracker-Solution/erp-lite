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
    @page { margin: 9mm 8mm; }
    body { margin: 0; font-family: Helvetica, sans-serif; color: #182d29; }
    h1 { margin: 0; font-size: 17pt; color: #245c4c; }
    th, td { font-size: 10.5pt; line-height: 1.15; border-color: #82958f; }
    th { font-size: 10pt; background: #dcece5; padding: 5pt 2pt; }
    th:first-child { width: 10%; }
    th:nth-child(2) { width: 21%; }
    td { padding: 3pt 2pt; }
    hr { border: 0; border-top: 1pt solid #245c4c; margin: 6pt 0; }
    .signatures { margin-top: 24pt !important; }
    .signatures td { width: 50%; }
    .requisition { border-color: #82958f; }
    .requisition tbody tr:nth-child(even) { background: #f2f6f4; }
    .requisition td:first-child, .requisition td:nth-child(2) { text-align: left !important; }
    .requisition td:last-child { font-weight: bold; background: #e5f1eb; }
@endisset
</style>

@if(\Illuminate\Support\Facades\Route::currentRouteName() == 'today.requisitions.export')
    <table style="width: 100% ; border: unset !important;">
        <tbody>
{{--        @include('common.report_header')--}}
        </tbody>
    </table>
@isset($pages)
        <h1>Today's Requisition</h1>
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
            @foreach($page['headers'] as $header)
                <th>{{ $header }}</th>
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
