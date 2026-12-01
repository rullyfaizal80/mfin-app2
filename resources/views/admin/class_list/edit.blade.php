@extends('layouts.app')

@section('title', 'Edit Kelas | MFIN')

@section('content')
    <div class="d-flex justify-content-between flex-wrap flex-md-nowrap align-items-center pt-3 pb-2 mb-3 border-bottom">
        <h1 class="h2">Edit Kelas: <span class="text-primary">{{ $data->title }}</span></h1>
        <div class="btn-toolbar mb-2 mb-md-0">
            <a href="{{ route('class_list.index') }}" class="btn btn-sm btn-outline-secondary">
                <i class="bi bi-arrow-left-circle"></i> Kembali
            </a>
        </div>
    </div>

    @if ($errors->any())
        <div class="alert alert-danger alert-dismissible fade show mb-4" role="alert">
            <strong>Terjadi Kesalahan!</strong>
            <ul class="mb-0">
                @foreach ($errors->all() as $error)
                    <li>{{ $error }}</li>
                @endforeach
            </ul>
            <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
        </div>
    @endif

    <form action="{{ route('class_list.update', $data->id) }}" method="POST">
        @csrf
        @method('PUT')

        <div class="row">
            {{-- KOLOM KIRI: Class List Details --}}
            <div class="col-md-6 mb-4">
                <div class="card h-100">
                    <div class="card-header bg-body-tertiary fw-bold">
                        Class List Details
                    </div>
                    <div class="card-body">
                        <div class="mb-3 row">
                            <label for="cschool_id" class="col-sm-4 col-form-label text-sm-end">Sekolah</label>
                            <div class="col-sm-8">
                                <select id="cschool_id" name="cschool_id" class="form-select form-select-sm">
                                    <option value="0">- Pilih Sekolah -</option>
                                    @foreach($dropdowns['schools'] as $item)
                                        <option value="{{ $item->id }}" {{ old('cschool_id', $data->cschool_id) == $item->id ? 'selected' : '' }}>{{ $item->name }}</option>
                                    @endforeach
                                </select>
                            </div>
                        </div>

                        <div class="mb-3 row">
                            <label for="title" class="col-sm-4 col-form-label text-sm-end">Nama <span class="text-danger">*</span></label>
                            <div class="col-sm-8">
                                <input type="text" class="form-control form-control-sm @error('title') is-invalid @enderror" id="title" name="title" value="{{ old('title', $data->title) }}" maxlength="255" required>
                                @error('title')
                                    <div class="invalid-feedback">{{ $message }}</div>
                                @enderror
                            </div>
                        </div>

                        <div class="mb-3 row">
                            <label for="cyear_id" class="col-sm-4 col-form-label text-sm-end">Tahun Ajaran</label>
                            <div class="col-sm-8">
                                <select id="cyear_id" name="cyear_id" class="form-select form-select-sm">
                                    <option value="0">- Pilih Tahun Ajaran -</option>
                                    @foreach($dropdowns['years'] as $item)
                                        <option value="{{ $item->id }}" {{ old('cyear_id', $data->cyear_id) == $item->id ? 'selected' : '' }}>{{ $item->title }}</option>
                                    @endforeach
                                </select>
                            </div>
                        </div>

                        <div class="mb-3 row">
                            <label for="csubject_id" class="col-sm-4 col-form-label text-sm-end">Jurusan</label>
                            <div class="col-sm-8">
                                <select id="csubject_id" name="csubject_id" class="form-select form-select-sm">
                                    <option value="0">- Pilih Jurusan -</option>
                                    @foreach($dropdowns['subjects'] as $item)
                                        <option value="{{ $item->id }}" {{ old('csubject_id', $data->csubject_id) == $item->id ? 'selected' : '' }}>{{ $item->title }}</option>
                                    @endforeach
                                </select>
                            </div>
                        </div>

                        <div class="mb-3 row">
                            <label for="cgrade_id" class="col-sm-4 col-form-label text-sm-end">Tingkat</label>
                            <div class="col-sm-8">
                                <select id="cgrade_id" name="cgrade_id" class="form-select form-select-sm">
                                    <option value="0">- Pilih Tingkat -</option>
                                    @foreach($dropdowns['grades'] as $item)
                                        <option value="{{ $item->id }}" {{ old('cgrade_id', $data->cgrade_id) == $item->id ? 'selected' : '' }}>{{ $item->title }}</option>
                                    @endforeach
                                </select>
                            </div>
                        </div>

                        <div class="mb-3 row">
                            <label for="cgroup_id" class="col-sm-4 col-form-label text-sm-end">Grup</label>
                            <div class="col-sm-8">
                                <select id="cgroup_id" name="cgroup_id" class="form-select form-select-sm">
                                    <option value="0">- Pilih Grup -</option>
                                    @foreach($dropdowns['groups'] as $item)
                                        <option value="{{ $item->id }}" {{ old('cgroup_id', $data->cgroup_id) == $item->id ? 'selected' : '' }}>{{ $item->title }}</option>
                                    @endforeach
                                </select>
                            </div>
                        </div>

                        <div class="mb-3 row">
                            <label for="ctype_id" class="col-sm-4 col-form-label text-sm-end">Tipe</label>
                            <div class="col-sm-8">
                                <select id="ctype_id" name="ctype_id" class="form-select form-select-sm">
                                    <option value="0">- Pilih Tipe -</option>
                                    @foreach($dropdowns['types'] as $item)
                                        <option value="{{ $item->id }}" {{ old('ctype_id', $data->ctype_id) == $item->id ? 'selected' : '' }}>{{ $item->title }}</option>
                                    @endforeach
                                </select>
                            </div>
                        </div>
                    </div>
                </div>
            </div>

            {{-- KOLOM KANAN: Parent Class --}}
            <div class="col-md-6 mb-4">
                <div class="card h-100">
                    <div class="card-header bg-body-tertiary fw-bold">
                        Parent Class
                    </div>
                    <div class="card-body">
                        <div class="mb-3 row">
                            <label for="parent1_id" class="col-sm-4 col-form-label text-sm-end">Parent 1</label>
                            <div class="col-sm-8">
                                <select id="parent1_id" name="parent1_id" class="form-select form-select-sm">
                                    <option value="0">-Choose Teacher 1-</option>
                                    @foreach($dropdowns['teachers'] as $item)
                                        <option value="{{ $item->id }}" {{ old('parent1_id', $data->parent1_id) == $item->id ? 'selected' : '' }}>{{ $item->fullname }}</option>
                                    @endforeach
                                </select>
                            </div>
                        </div>

                        <div class="mb-3 row">
                            <label for="parent2_id" class="col-sm-4 col-form-label text-sm-end">Parent 2</label>
                            <div class="col-sm-8">
                                <select id="parent2_id" name="parent2_id" class="form-select form-select-sm">
                                    <option value="0">-Choose Teacher 2-</option>
                                    @foreach($dropdowns['teachers'] as $item)
                                        <option value="{{ $item->id }}" {{ old('parent2_id', $data->parent2_id) == $item->id ? 'selected' : '' }}>{{ $item->fullname }}</option>
                                    @endforeach
                                </select>
                            </div>
                        </div>

                        <div class="mt-4">
                            <span class="text-danger small">(* Mandatory</span>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        {{-- TOMBOL SUBMIT --}}
        <div class="row">
            <div class="col-12 text-center my-3">
                <button type="submit" name="save" class="btn btn-primary px-4 me-2">
                    <i class="bi bi-save"></i> Save
                </button>
                <a href="{{ route('class_list.index') }}" class="btn btn-secondary px-4">
                    <i class="bi bi-x-circle"></i> Cancel
                </a>
            </div>
        </div>
    </form>
@endsection