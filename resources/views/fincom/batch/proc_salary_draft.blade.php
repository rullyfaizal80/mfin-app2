@extends('layouts.app')

@section('title', $page_title . ' | MIMHa Finance')

@section('content')
<div class="d-flex justify-content-between flex-wrap flex-md-nowrap align-items-center pt-3 pb-2 mb-3 border-bottom">
    <div>
        <h1 class="h3">{{ $page_title }}</h1>
        <p class="text-muted mb-0">
            Periode: <strong>{{ date('d M Y', strtotime($period->period_start)) }}</strong> s/d <strong>{{ date('d M Y', strtotime($period->period_end)) }}</strong>
        </p>
    </div>
    <div class="btn-toolbar mb-2 mb-md-0 gap-2">
        <a href="{{ route('fincom.batch.lproc', $period_id) }}" class="btn btn-sm btn-outline-secondary">
            <i class="bi bi-arrow-left"></i> Kembali
        </a>
    </div>
</div>

@if(session('success'))
    <div class="alert alert-success alert-dismissible fade show" role="alert">
        {{ session('success') }}
        <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
    </div>
@endif

@if(session('error'))
    <div class="alert alert-danger alert-dismissible fade show" role="alert">
        {{ session('error') }}
        <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
    </div>
@endif

<div class="row" id="batchApp"
    data-url="{{ route('fincom.batch.process_salary_draft_chunk', $period_id) }}"
    data-token="{{ csrf_token() }}"
    data-total="{{ $total_guru }}"
    data-sudah="{{ $sudah_proses }}">
    <div class="col-md-4">
        <div class="card shadow-sm mb-4">
            <div class="card-header bg-warning text-dark">
                <h5 class="card-title mb-0"><i class="bi bi-sliders"></i> Panel Kontrol Draft Gaji</h5>
            </div>
            <div class="card-body text-center">
                <p>Generate draft gaji guru beserta potongan pinjaman &amp; tanggungan siswa.</p>
                <hr>
                <button id="btnRun" class="btn btn-success btn-lg w-100 mb-2 fw-bold">
                    <i class="bi bi-play-fill"></i> MULAI DRAFT GAJI
                </button>
                <button id="btnStop" class="btn btn-danger btn-lg w-100 mb-3 fw-bold" disabled>
                    <i class="bi bi-stop-fill"></i> HENTIKAN (STOP)
                </button>

                <form action="{{ route('fincom.batch.reset_salary_draft', $period_id) }}" method="POST" id="resetDraftForm">
                    @csrf
                    <button type="submit" class="btn btn-outline-danger btn-sm w-100" {{ $has_final ? 'disabled' : '' }}>
                        <i class="bi bi-arrow-counterclockwise"></i> Reset Draft Periode Ini
                    </button>
                    @if($has_final)
                        <small class="text-danger d-block mt-1">Reset terkunci karena sudah ada gaji berstatus FINAL.</small>
                    @endif
                </form>
            </div>
            <div class="card-footer bg-body-tertiary text-center">
                <span id="statusBadge" class="badge bg-secondary p-2 fs-6">Status: MENUNGGU</span>
            </div>
        </div>
    </div>

    <div class="col-md-8">
        <div class="card shadow-sm">
            <div class="card-header bg-dark text-white d-flex justify-content-between align-items-center flex-wrap gap-2">
                <h5 class="card-title mb-0"><i class="bi bi-terminal"></i> Log Aktivitas</h5>
                <div>
                    <span class="badge bg-secondary me-1">Total: <span id="count_total">{{ $total_guru }}</span></span>
                    <span class="badge bg-success me-1">Sudah: <span id="count_sudah">{{ $sudah_proses }}</span></span>
                    <span class="badge bg-warning text-dark me-1">Belum: <span id="count_belum">{{ $belum_proses }}</span></span>
                    <span class="badge bg-primary">Sesi Ini: <span id="count_sesi">0</span></span>
                </div>
            </div>
            <div class="card-body bg-black text-success" style="height: 380px; overflow-y: auto; font-family: monospace; font-size: 13px;" id="consoleLog">
                &gt; Sistem siap.<br>
                &gt; Menunggu perintah proses draft gaji guru...<br>
            </div>
        </div>
    </div>
</div>
@endsection

@push('scripts')
<script>
$(document).ready(function() {
    const $app = $('#batchApp');
    const processUrl = $app.data('url');
    const csrfToken = $app.data('token');
    const countTotal = parseInt($app.data('total'), 10) || 0;
    let countSudah = parseInt($app.data('sudah'), 10) || 0;
    let countSesi = 0;
    let isFinish = false;
    let xhrRequest = null;

    function addLog(message, type = 'success') {
        const cls = type === 'error' ? 'text-danger' : (type === 'warning' ? 'text-warning' : 'text-success');
        const safeText = $('<div>').text(message).html();
        const $log = $('#consoleLog');
        $log.append('<span class="' + cls + '">' + safeText + '</span><br>');
        $log.scrollTop($log[0].scrollHeight);
    }

    function stopProcess(label = 'Status: DIHENTIKAN') {
        isFinish = true;
        if (xhrRequest) {
            xhrRequest.abort();
            xhrRequest = null;
        }
        $('#btnRun').prop('disabled', false).removeClass('btn-secondary').addClass('btn-success');
        $('#btnStop').prop('disabled', true);
        if ($('#statusBadge').text() !== 'Status: SELESAI') {
            $('#statusBadge').removeClass('bg-warning text-dark bg-secondary bg-success').addClass('bg-danger text-white').text(label);
        }
    }

    function runProcessChunk() {
        if (isFinish) return;

        xhrRequest = $.ajax({
            url: processUrl,
            type: 'POST',
            data: { _token: csrfToken },
            dataType: 'json',
            success: function(res) {
                if (res.status === 'error') {
                    addLog('> ERROR: ' + (res.message || 'Terjadi kesalahan pada server.'), 'error');
                    stopProcess('Status: ERROR');
                    return;
                }

                if (res.status === 'finished') {
                    isFinish = true;
                    $('#count_belum').text(0);
                    $('#btnRun').prop('disabled', false).removeClass('btn-secondary').addClass('btn-success');
                    $('#btnStop').prop('disabled', true);
                    $('#statusBadge').removeClass('bg-warning text-dark bg-danger bg-secondary').addClass('bg-success text-white').text('Status: SELESAI');
                    addLog('======================================');
                    addLog('> SELURUH DRAFT GAJI GURU TELAH SELESAI DIPROSES!');
                    return;
                }

                if (res.status === 'processing') {
                    const processed = parseInt(res.processed_count, 10) || 0;
                    const failed = parseInt(res.failed_count, 10) || 0;

                    if (Array.isArray(res.warnings) && res.warnings.length > 0) {
                        res.warnings.forEach(function(w) {
                            addLog('> CATATAN: ' + w, 'warning');
                        });
                    }

                    if (Array.isArray(res.errors) && res.errors.length > 0) {
                        res.errors.forEach(function(err) {
                            addLog('> GAGAL: ' + err, 'error');
                        });
                    }

                    if (processed <= 0) {
                        addLog('> PERINGATAN: 0 data berhasil pada sesi ini. Proses dihentikan agar tidak loop.', 'warning');
                        stopProcess('Status: PERLU CEK');
                        return;
                    }

                    countSesi += processed;
                    countSudah += processed;
                    const sisa = Math.max(0, countTotal - countSudah);

                    $('#count_sesi').text(countSesi);
                    $('#count_sudah').text(countSudah);
                    $('#count_belum').text(sisa);

                    addLog('> Memproses... [ ' + processed + ' guru sukses' + (failed > 0 ? ', ' + failed + ' gagal' : '') + ' ]');

                    if (!isFinish) {
                        runProcessChunk();
                    }
                }
            },
            error: function(xhr, status) {
                if (status === 'abort') {
                    addLog('> Koneksi dihentikan pengguna.', 'warning');
                    return;
                }
                let msg = 'Koneksi terputus / Internal Server Error.';
                if (xhr.responseJSON && xhr.responseJSON.message) {
                    msg = xhr.responseJSON.message;
                } else if (xhr.status) {
                    msg = 'HTTP ' + xhr.status + ': ' + xhr.statusText;
                }
                addLog('> ERROR: ' + msg, 'error');
                stopProcess('Status: ERROR');
            }
        });
    }

    $('#btnRun').on('click', function() {
        isFinish = false;
        $('#btnRun').prop('disabled', true).removeClass('btn-success').addClass('btn-secondary');
        $('#btnStop').prop('disabled', false);
        $('#statusBadge').removeClass('bg-secondary bg-danger bg-success').addClass('bg-warning text-dark').text('Status: MEMPROSES...');
        addLog('======================================');
        addLog('> Memulai proses massal draft gaji (30 guru / sesi)...');
        runProcessChunk();
    });

    $('#btnStop').on('click', function() {
        stopProcess();
        addLog('> PROSES DIHENTIKAN OLEH PENGGUNA.', 'warning');
    });

    $('#resetDraftForm').on('submit', function(e) {
        if (!confirm('Yakin ingin menghapus seluruh draft gaji guru dan log proses pada periode ini?')) {
            e.preventDefault();
        }
    });
});
</script>
@endpush