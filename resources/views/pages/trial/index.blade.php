<!doctype html>
<html lang="id"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><meta name="csrf-token" content="{{ csrf_token() }}"><title>Digital Henkaten</title>
<style>html,body{margin:0;width:100%;height:100%;font-family:Arial,sans-serif}#trialScreen{width:100%;height:100%;border:0;display:block}#trialLoading{position:fixed;inset:0;display:grid;place-content:center;background:#f7f6f3;color:#171711;z-index:2}#trialLoading[hidden]{display:none}#trialError{padding:24px}#trialError[hidden]{display:none}</style>
</head><body data-trial-account="{{ auth()->id() }}">
<div id="trialLoading" role="status">Mode trial · Menyiapkan data contoh lokal…</div>
<div id="trialError" role="alert" hidden></div>
<iframe id="trialScreen" name="trialScreen" title="Digital Henkaten mode trial" allowfullscreen></iframe>
@php $trialVersion = max(array_map(fn ($file) => filemtime(public_path('js/'.$file)), ['trial-app.js','trial-model.js','trial-storage.js','trial-import.js'])); @endphp
<script type="module" src="{{ asset('js/trial-app.js') }}?v={{ $trialVersion }}"></script>
</body></html>
