// The data table's Alpine component, on the root of datatable.blade.php: x-data="datalogixDataTable({ key, modals,
// columnFilterModels })". The page gets it once, through Livewire's @assets, before the first table it renders.
;(() => {
  const register = () =>
    window.Alpine.data('datalogixDataTable', ({ key, modals, columnFilterModels }) => ({
      // The table's key, the first argument of the component's actions, and its modals.
      key,
      modals,
      // The columns (order, widths, visibility, pins) belong to the table component, which sits inside this one:
      // this is the way to it for what is outside of it, the settings menu.
      table: null,
      ready: false,
      // The panel of collapsibleFilters(), closed to begin with.
      filtersOpen: false,
      columnFilterModels,

      init() {
        // Without selection, expansion or column features the table has no x-data, and Alpine.$data() would hand
        // back this very scope.
        this.$nextTick(() => {
          const container = this.$root.querySelector('[data-tallkit-table-container]')

          this.table = container?.hasAttribute('x-data') ? window.Alpine.$data(container) : null
        })
      },

      get visibleColumns() {
        return this.table?.columnVisibility ?? {}
      },

      columnReset() {
        this.table?.columnReset()
      },

      // The columns the user sees, in the order they see them: what an export starts from.
      get exportLayout() {
        return this.table ? this.table.columnOrder.filter((name) => this.table.columnVisibility[name] !== false) : null
      },

      clearColumnFilter(model) {
        const current = this.$wire.$get(model)
        const isEmpty = (value) =>
          value === null ||
          value === undefined ||
          value === '' ||
          (typeof value === 'object' && Object.values(value).every(isEmpty))

        if (isEmpty(current)) return

        // '', [] or a range with both ends '' (not null) so a filter's default value is not put back. A range keeps
        // its ends: its inputs write into them, which they can't do in a string or an empty array.
        this.$wire.$set(
          model,
          Array.isArray(current)
            ? []
            : typeof current === 'object'
              ? Object.fromEntries(Object.keys(current).map((end) => [end, '']))
              : '',
        )
      },

      // A column filter can only be reached through its column, so hiding the column clears the filter (left
      // applied, it would silently narrow the table). The table only announces what the user does, so filters that
      // arrive hidden (URL, ->hide()) are left alone.
      columnVisibilityChanged(change) {
        const model = this.columnFilterModels[change.name]

        if (!change.visible && model) this.clearColumnFilter(model)
      },

      // Calls one of the component's actions on this table, then closes the export or import modal.
      callAndClose(method, modal) {
        return this.$wire[method](this.key).then(() =>
          this.$dispatch('tallkit:modal-close', { name: this.modals[modal] }),
        )
      },

      // The export modal, for the selected rows (null: everything the table lists) in the columns the user sees.
      // Both go along with the call (deferred $set), which keeps the table key as its only argument, what the
      // buttons' wire:target matches. A copy of the selection: given the table's own array, Livewire would empty it
      // in place when the server forgets it.
      openExport(recordKeys = null) {
        this.$wire.$set('dataTableExportRecordKeys', recordKeys === null ? null : [...recordKeys], false)
        this.$wire.$set('dataTableExportColumnOrder', this.exportLayout ?? [], false)

        return this.$wire
          .openDataTableExport(this.key)
          .then(() => this.$dispatch('tallkit:modal-show', { name: this.modals.export }))
      },

      openImport() {
        return this.$wire
          .openDataTableImport(this.key)
          .then(() => this.$dispatch('tallkit:modal-show', { name: this.modals.import }))
      },

      // A bulk action on the selection (all matching rows, or these ids), after its confirmation. The selection goes
      // along with the calls (deferred $set), which are left with the table and action names: what lets the button's
      // wire:target match its own calls. Only a confirm()/authorize() closure (resolveConfirm) needs the server to
      // look at the selection before asking; a fixed message (or none) comes as confirm.
      runBulkAction(
        name,
        { selectedIds, allMatching, confirm = null, resolveConfirm = false, danger = false, keepSelection = false },
      ) {
        // A copy of the selection: given the table's own array, Livewire would empty it in place when the server
        // forgets it after the call, and the selection on screen with it.
        const select = () => {
          this.$wire.$set('dataTableBulkRecordKeys', [...selectedIds], false)
          this.$wire.$set('dataTableBulkAllMatching', allMatching, false)
        }
        const run = () => {
          select()

          return this.$wire
            .runDataTableBulkAction(this.key, name)
            .then(() => keepSelection || this.table?.resetSelection())
        }
        // tallkit's confirmation, which the page's tk:html renders (the browser's own without it); no message, no ask.
        const confirmThenRun = (message) =>
          message ? window.tallkit.confirm({ message, danger }).then((confirmed) => confirmed && run()) : run()

        if (!resolveConfirm) return confirmThenRun(confirm)

        select()

        return this.$wire.resolveDataTableBulkConfirmMessage(this.key, name).then(confirmThenRun)
      },

      // A refused edit puts its cell's fields back to the saved value (the server's render can't uncheck what the
      // user checked): one listener for the whole table rather than one per cell.
      cellRefused(cell) {
        this.$root.querySelectorAll('[data-datatable-cell]').forEach((el) => {
          if (el.dataset.datatableCell !== cell) return

          el.querySelectorAll('input, select, textarea').forEach((field) => {
            if (field.type === 'checkbox' || field.type === 'radio') field.checked = field.defaultChecked
            else if (field.tagName === 'SELECT')
              [...field.options].forEach((option) => (option.selected = option.defaultSelected))
            // A combobox keeps its value in its own Alpine state; its hidden field's value is its default too.
            else if (field.hasAttribute('data-datatable-saved'))
              window.Alpine.$data(field).value = field.dataset.datatableSaved || null
            else field.value = field.defaultValue
          })
        })
      },
    }))

  // On the first page load the script comes before Alpine starts; added later (a table rendered by an update, or
  // after wire:navigate), Alpine is already there.
  if (window.Alpine) register()
  else document.addEventListener('alpine:init', register)
})()
