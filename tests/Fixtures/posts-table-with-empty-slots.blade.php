<div>
    <x-datatable :builder="$this->posts()">
        <x-slot:empty>
            <a href="/posts/create">Write the first post</a>
        </x-slot:empty>
        <x-slot:empty-search>
            <p>Nothing like that here.</p>
        </x-slot:empty-search>
    </x-datatable>
</div>
