<div class="small d-flex align-items-center">
    <span class="font-weight-bold fs-5 me-3">{{ $item->name }}</span>
    <div class="border rounded-pill px-2 py-1 d-inline-block me-3">
        @lang('igniter.reservation::default.dining_area_items.text_type_'.$item->type)
    </div>
    <span class="text-muted">{{ $item->width }} &times; {{ $item->height }}</span>
</div>
