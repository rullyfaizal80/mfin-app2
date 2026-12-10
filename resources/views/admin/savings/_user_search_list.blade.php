@forelse ($users as $user)
    <div class="user-item" 
         data-id="{{ $user->id }}" 
         data-name="{{ $user->fullname }}"
         data-type="{{ $user->user_type }}">
        <div class="d-flex justify-content-between align-items-center gap-3">
            <div>
                <strong class="d-block user-fullname">{{ $user->fullname }}</strong>
                <small class="text-body-secondary" style="font-size: 0.8rem;">
                    @if($user->user_type === 'student')
                        Kelas: {{ $user->class_name ?? '-' }} &bull; NIS: {{ $user->nis ?? '-' }}
                    @else
                        NIK: {{ $user->nik ?? '-' }}
                    @endif
                </small>
            </div>
            <span class="badge {{ $user->user_type === 'teacher' ? 'bg-warning text-dark' : 'bg-info text-dark' }}">
                {{ $user->user_type === 'teacher' ? 'GURU' : ($user->user_type === 'student' ? 'SISWA' : strtoupper($user->user_type)) }}
            </span>
        </div>
    </div>
@empty
    <div class="p-3 text-center text-body-secondary small">Nasabah tidak ditemukan.</div>
@endforelse