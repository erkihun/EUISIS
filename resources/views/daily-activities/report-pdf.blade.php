<!doctype html>
<html lang="{{ app()->getLocale() }}" dir="ltr"><head><meta charset="utf-8"><title>{{ $title }}</title>
@include('pdf.partials.typography', ['variant' => 'report'])
<style>
@page { margin: 14mm 10mm; }
body { font-size: 8.5px; color: #172033; }
h1 { font-size: 18px; font-weight: normal; margin: 0 0 6px; color: #173b63; }
.header { border-bottom: 3px solid #173b63; padding-bottom: 10px; }
.meta { line-height: 1.7; margin: 10px 0; }
table { width: 100%; border-collapse: collapse; table-layout: fixed; }
thead { display: table-header-group; } tr { page-break-inside: avoid; }
th { background: #173b63; color: white; font-weight: normal; text-align: left; }
th,td { padding: 5px 4px; border: 1px solid #d6dde6; word-wrap: break-word; vertical-align: top; }
.note { font-size: 8.5px; color: #526176; line-height: 1.6; margin-top: 12px; }
</style></head><body>
<div class="header"><h1>{{ $title }}</h1>{{ app(App\Services\Branding\BrandingService::class)->formalLine() }}</div>
<div class="meta">{{ $period }}<br>{{ $generated }}</div>
@if (! empty($truncated))<p class="note" style="color:#8a4b00;margin:0 0 8px">{{ $truncatedNotice ?? __('daily-activities.reports.truncated', ['count' => count($rows)]) }}</p>@endif
{{-- One long auto-layout table costs DomPDF memory and time far beyond its size; fixed-layout tables of 100 rows keep a large report printable. --}}
@forelse (array_chunk($rows, 100) as $chunk)
<table><thead><tr>@foreach ($headings as $heading)<th>{{ $heading }}</th>@endforeach</tr></thead><tbody>
@foreach ($chunk as $row)
<tr>@foreach ($row as $cell)<td>{{ $cell }}</td>@endforeach</tr>
@endforeach
</tbody></table>
@empty
<table><thead><tr>@foreach ($headings as $heading)<th>{{ $heading }}</th>@endforeach</tr></thead><tbody><tr><td colspan="{{ count($headings) }}">—</td></tr></tbody></table>
@endforelse
<p class="note">{{ $note }}</p>
<script type="text/php">if (isset($pdf)) { $pdf->page_text(760, 570, "{PAGE_NUM} / {PAGE_COUNT}", null, 8); }</script>
</body></html>
