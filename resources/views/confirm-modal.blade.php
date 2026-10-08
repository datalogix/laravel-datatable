@props(['builder'])
<tk:modal
    name="{{ $livewire->dataTableModalName('confirm', $builder) }}"
    title="Are you sure?"
    class="[:where(&)]:max-w-sm"
>
    <tk:text
        variant="subtle"
        label=" "
        x-text="confirmMessage"
    />

    <div class="flex items-center gap-2 mt-10">
        <tk:modal.close label="Cancel" />

        <tk:button
            x-show="!confirmDanger"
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
