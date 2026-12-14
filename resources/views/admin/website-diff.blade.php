@extends('admin.layout')
@section('title', 'Compare: '.$label)
@section('content')
<style>
    .a-diff { font: 12px/1.5 ui-monospace, monospace; background: #fff; border: 1px solid #ddd; border-radius: 8px; overflow-x: auto; }
    .a-diff div { white-space: pre-wrap; word-break: break-all; padding: 0 8px; }
    .a-diff .d-add { background: #e6f7ea; } .a-diff .d-del { background: #fdecec; text-decoration: line-through; color: #8a1c1c; } .a-diff .d-gap { color: #999; background: #f6f6f6; }
</style>
<h1>{{ $label }} <small class="muted">{{ $v->lang === 'sw' ? 'Kiswahili' : 'English' }}</small></h1>
<p class="small"><a href="/admin/website/{{ $v->lang }}/{{ $v->page }}">&larr; Back to the editor</a> · Version #{{ $v->id }} ({{ $v->status }}) compared with the live page. <span style="background:#e6f7ea">Green</span> is only in #{{ $v->id }}; <span style="background:#fdecec">red</span> is only on the live page.</p>
@if ($rows === null)
    <div class="a-alert warn">These pages are too different to compare line by line.</div>
@elseif (! $rows)
    <div class="a-card"><p>No difference: this version is the same as the live page.</p></div>
@else
    <div class="a-diff">
        @foreach ($rows as [$op, $text])
            <div class="{{ ['+' => 'd-add', '-' => 'd-del', '…' => 'd-gap'][$op] ?? '' }}">{{ $op === '…' ? '…' : $op.' '.$text }}</div>
        @endforeach
    </div>
@endif
@endsection
