@extends('layouts.app')

@section('title', 'User Manager | MFIN')

@section('content')
    <div class="d-flex justify-content-between flex-wrap flex-md-nowrap align-items-center pt-3 pb-2 mb-3 border-bottom">
        <h1 class="h2">User Manager</h1>
        <div class="btn-toolbar mb-2 mb-md-0">
            <a href="{{ route ('admin.user.create') }}" class="btn btn-sm btn-outline-primary"><i class="bi bi-plus-circle me-1"></i>New User</a>
        </div>
    </div>

    <div class="card">
        <div class="card-header bg-body-tertiary">
            {{-- [PERUBAHAN 1] Tambahkan ID pada form --}}
            <form id="user-filter-form" action="{{ route('admin.user.index') }}" method="GET">
                <div class="d-flex justify-content-between align-items-center flex-wrap gap-2">
                    <div class="input-group input-group-sm" style="max-width: 300px;">
                        <input type="text" id="user-search-input" class="form-control" name="search" placeholder="Ketik untuk mencari..." value="{{ $searchTerm ?? '' }}">
                        <span class="input-group-text"><i class="bi bi-search"></i></span>
                    </div>
                    <div class="input-group input-group-sm justify-content-end" style="max-width: 200px;">
                        <label class="input-group-text">Show</label>
                        <select class="form-select" name="perPage" onchange="this.form.submit()">
                            <option value="10" {{ request('perPage', 10) == 10 ? 'selected' : '' }}>10</option>
                            <option value="25" {{ request('perPage') == 25 ? 'selected' : '' }}>25</option>
                            <option value="50" {{ request('perPage') == 50 ? 'selected' : '' }}>50</option>
                        </select>
                        <span class="input-group-text">entries</span>
                    </div>
                </div>
            </form>
        </div>
        
        {{-- [PERUBAHAN 3] Bungkus partial dengan container yang memiliki ID --}}
        <div id="user-table-container">
            @include('admin.user._user_table', ['users' => $users])
        </div>
    </div>
@endsection

@push('scripts')
{{-- [TAMBAHAN] JavaScript untuk pencarian live --}}
<script>
    document.addEventListener('DOMContentLoaded', function () {
    const tableContainer = document.getElementById('user-table-container');
    const searchInput = document.getElementById('user-search-input');
    const form = document.getElementById('user-filter-form');
    let debounceTimer;

    function fetchTableData(url) {
        fetch(url, {
            headers: { 'X-Requested-With': 'XMLHttpRequest' }
        })
        .then(response => response.text())
        .then(html => {
            tableContainer.innerHTML = html;
            window.history.pushState({ path: url }, '', url);
        })
        .catch(error => console.error('Error fetching table data:', error));
    }

    // Event listener saat mengetik pencarian
    searchInput.addEventListener('keyup', function () {
        clearTimeout(debounceTimer);
        debounceTimer = setTimeout(() => {
            const formData = new FormData(form);
            const params = new URLSearchParams(formData);
            const url = `{{ route('admin.user.index') }}?${params.toString()}`;
            fetchTableData(url);
        }, 500);
    });

    // Event listener untuk klik tombol paginasi
    tableContainer.addEventListener('click', function(event) {
        if (event.target.tagName === 'A' && event.target.closest('.page-item')) {
            event.preventDefault();
            const url = event.target.href;
            if (url) {
                fetchTableData(url);
            }
        }
    });
});
</script>
@endpush