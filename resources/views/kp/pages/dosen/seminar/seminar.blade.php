@extends('kp.layouts.dashboard')

@section('content')
    <!-- Content Header (Page header) -->
    <div class="content-header">
        <div class="container-fluid">
            <div class="row mb-2">
                <div class="col-sm-6">
                    <h1 class="m-0">{{ $title }}</h1>
                </div><!-- /.col -->
                <div class="col-sm-6">
                    <ol class="breadcrumb float-sm-right">
                        <li class="breadcrumb-item"><a href="#">{{ $title }}</a></li>
                        <li class="breadcrumb-item active">Home</li>
                    </ol>
                </div><!-- /.col -->
            </div><!-- /.row -->
        </div><!-- /.container-fluid -->
    </div>
    <!-- /.content-header -->

    <!-- Main content -->
    <section class="content">
        <div class="container-fluid">

            <div class="row">
                <div class="col-12">
                    <div class="card card-primary card-outline">
                        <div class="card-header d-flex p-0">
                            <h3 class="card-title p-3">Tabel {{ $title }}</h3>
                            <ul class="nav nav-pills ml-auto p-2">
                                <li class="nav-item"><a class="nav-link active" href="#tab_1" data-toggle="tab">Seminar
                                        Review</a>
                                </li>
                                <li class="nav-item"><a class="nav-link" href="#tab_2" data-toggle="tab">Seminar
                                        Diterima</a></li>
                                <li class="nav-item"><a class="nav-link" href="#tab_3" data-toggle="tab">Seminar
                                        Revisi</a></li>
                            </ul>
                        </div>
                        <div class="card-body">
                            <div class="alert alert-info">
                                <i class="fas fa-info-circle mr-2"></i>
                                Halaman ini menampilkan status seminar KP mahasiswa bimbingan. Penilaian pembimbing dilakukan melalui menu <strong>Penilaian Pembimbing</strong>, sedangkan penilaian penguji melalui form yang disediakan Himpunan saat pelaksanaan seminar.
                            </div>
                            <div class="tab-content">
                                <div class="tab-pane active" id="tab_1">
                                    <table id="example1" class="table table-bordered">
                                        <thead>
                                            <tr>
                                                <th>No</th>
                                                <th>Mahasiswa</th>
                                                <th>Prodi</th>
                                                <th>Judul KP</th>
                                                <th>Status</th>
                                            </tr>
                                        </thead>
                                        <tbody>
                                            @php
                                                $no = 1;
                                            @endphp
                                            @foreach ($seminars_review as $seminar)
                                                <tr>
                                                    <td>{{ $no++ }}</td>
                                                    <td>
                                                        {{ optional($seminar->mahasiswa)->nama ?? '-' }}
                                                        {{ optional($seminar->mahasiswa)->nim ? '(' . $seminar->mahasiswa->nim . ')' : '' }}
                                                    </td>
                                                    <td>
                                                        {{ optional($seminar->mahasiswa)->prodi ?? '-' }}
                                                    </td>
                                                    <td>
                                                        {{ $seminar->judul_laporan ?: (optional($seminar->pengajuan)->judul ?? '-') }}
                                                    </td>
                                                    <td>
                                                        <span class="badge bg-secondary">{{ $seminar->status_label ?: 'Review' }}</span>
                                                    </td>
                                                </tr>
                                            @endforeach

                                        </tbody>
                                        <tfoot>
                                            <tr>
                                                <th>No</th>
                                                <th>Mahasiswa</th>
                                                <th>Prodi</th>
                                                <th>Judul KP</th>
                                                <th>Status</th>
                                            </tr>
                                        </tfoot>
                                    </table>
                                </div>

                                <div class="tab-pane" id="tab_2">
                                    <table id="example2" class="table table-bordered">
                                        <thead>
                                            <tr>
                                                <th>No</th>
                                                <th>Mahasiswa</th>
                                                <th>Prodi</th>
                                                <th>Judul KP</th>
                                                <th>Status</th>
                                            </tr>
                                        </thead>
                                        <tbody>
                                            @php
                                                $no = 1;
                                            @endphp
                                            @foreach ($seminars_acc as $seminar)
                                                <tr>
                                                    <td>{{ $no++ }}</td>
                                                    <td>
                                                        {{ optional($seminar->mahasiswa)->nama ?? '-' }}
                                                        {{ optional($seminar->mahasiswa)->nim ? '(' . $seminar->mahasiswa->nim . ')' : '' }}
                                                    </td>
                                                    <td>
                                                        {{ optional($seminar->mahasiswa)->prodi ?? '-' }}
                                                    </td>
                                                    <td>
                                                        {{ $seminar->judul_laporan ?: (optional($seminar->pengajuan)->judul ?? '-') }}
                                                    </td>
                                                    <td>
                                                        <span class="badge bg-success">{{ $seminar->status_label ?: 'Diterima' }}</span>
                                                    </td>
                                                </tr>
                                            @endforeach

                                        </tbody>
                                        <tfoot>
                                            <tr>
                                                <th>No</th>
                                                <th>Mahasiswa</th>
                                                <th>Prodi</th>
                                                <th>Judul KP</th>
                                                <th>Status</th>
                                            </tr>
                                        </tfoot>
                                    </table>
                                </div>

                                <div class="tab-pane" id="tab_3">
                                    <table id="example3" class="table table-bordered">
                                        <thead>
                                            <tr>
                                                <th>No</th>
                                                <th>Mahasiswa</th>
                                                <th>Prodi</th>
                                                <th>Judul KP</th>
                                                <th>Status</th>
                                            </tr>
                                        </thead>
                                        <tbody>
                                            @php
                                                $no = 1;
                                            @endphp
                                            @foreach ($seminars_revisi as $seminar)
                                                <tr>
                                                    <td>{{ $no++ }}</td>
                                                    <td>
                                                        {{ optional($seminar->mahasiswa)->nama ?? '-' }}
                                                        {{ optional($seminar->mahasiswa)->nim ? '(' . $seminar->mahasiswa->nim . ')' : '' }}
                                                    </td>
                                                    <td>
                                                        {{ optional($seminar->mahasiswa)->prodi ?? '-' }}
                                                    </td>
                                                    <td>
                                                        {{ $seminar->judul_laporan ?: (optional($seminar->pengajuan)->judul ?? '-') }}
                                                    </td>
                                                    <td>
                                                        <span class="badge bg-warning">{{ $seminar->status_label ?: 'Revisi' }}</span>
                                                    </td>
                                                </tr>
                                            @endforeach

                                        </tbody>
                                        <tfoot>
                                            <tr>
                                                <th>No</th>
                                                <th>Mahasiswa</th>
                                                <th>Prodi</th>
                                                <th>Judul KP</th>
                                                <th>Status</th>
                                            </tr>
                                        </tfoot>
                                    </table>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
    </section>
    <!-- /.content -->
@endsection




