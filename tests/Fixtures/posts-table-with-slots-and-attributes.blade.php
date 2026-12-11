<div>
    <x-datatable :builder="$this->posts()" class="mt-4" data-testid="posts-table">
        <x-slot:header class="mb-4">
            <h2>Posts header</h2>
        </x-slot:header>
        <x-slot:actions class="ms-auto">
            <a href="/posts/create">New post</a>
        </x-slot:actions>
    </x-datatable>
</div>
