<details class="a-more"><summary class="small">Edit or remove</summary>
    <form method="post" action="/admin/videos/{{ $v->id }}">@csrf
        @include('admin.video-fields', ['v' => $v])
        <button class="a-btn sm">Save</button>
    </form>
    <form method="post" action="/admin/videos/{{ $v->id }}/delete" data-confirm="Remove {{ $v->title }} from this list and the website?">@csrf<button class="a-link small">Remove</button></form>
</details>
