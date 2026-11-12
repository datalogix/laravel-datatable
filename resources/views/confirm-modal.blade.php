@php($modalName = $livewire->dataTableModalName('confirm', $builder))
<tk:modal
    name="{{ $modalName }}"
    title="Are you sure?"
    aria-describedby="{{ $modalName }}-message"
    class="[:where(&)]:max-w-sm"
>
    {{-- The message is only known on the client: tk:text renders nothing without content of its own, so it goes in a span. --}}
    <tk:text variant="subtle">
        <span id="{{ $modalName }}-message" x-text="confirmMessage"></span>
    </tk:text>

    <div class="mt-10 flex items-center gap-2">
        <tk:modal.close label="Cancel" />

        {{-- Two buttons: the variant is set on the server, whether the action is dangerous is only known on the client. --}}
        <tk:button
            x-show="! confirmDanger"
            data-tallkit-modal-auto-close
            variant="inverse"
            class="ms-auto"
            label="Confirm"
            x-on:click="confirmCallback && confirmCallback()"
        />
        <tk:button
            x-show="confirmDanger"
            x-cloak
            data-tallkit-modal-auto-close
            variant="danger"
            class="ms-auto"
            label="Confirm"
            x-on:click="confirmCallback && confirmCallback()"
        />
    </div>
</tk:modal>
