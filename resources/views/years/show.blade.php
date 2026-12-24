@extends('layouts.app')

@section('title', 'Master KPI '.$appraisalYear->year.' — GS Appraisal')

@section('content')
    @if ($errors->any())
        <div class="alert alert-error">
            <ul>
                @foreach ($errors->all() as $error)
                    <li>{{ $error }}</li>
                @endforeach
            </ul>
        </div>
    @endif
    @if (session('status'))
        <div class="alert alert-success">{{ session('status') }}</div>
    @endif

    @php
        $user = auth()->user();
        $isAdminUser = $user->isAdmin();
        $isSubmitterUser = $user->isSubmitter();
        $showActions = ! $appraisalYear->isArchived() && ($isAdminUser || $isSubmitterUser);
    @endphp

    <h1>Master KPI {{ $appraisalYear->year }}</h1>

    <p class="muted">
        {{ $appraisalYear->division?->name }}
        @if ($appraisalYear->isArchived())
            <span class="badge badge-archived">Arsip</span>
        @else
            <span class="badge badge-open">Berjalan</span>
        @endif
    </p>

    <p class="muted">
        Manager: {{ $appraisalYear->manager_name ?: '-' }} ·
        Finance Director: {{ $appraisalYear->finance_director_name ?: '-' }} ·
        Operation Director: {{ $appraisalYear->operation_director_name ?: '-' }} ·
        GM Operation: {{ $appraisalYear->gm_operation_name ?: '-' }}
    </p>

    <div style="margin-bottom: 16px;">
        @if ($isAdminUser)
            @if ($appraisalYear->isArchived())
                <form action="{{ route('years.archive.open', $appraisalYear->year) }}" method="POST" style="display:inline;">
                    @csrf
                    <button type="submit" class="btn btn-primary">Buka Arsip</button>
                </form>
            @else
                <form action="{{ route('years.archive.close', $appraisalYear->year) }}" method="POST" style="display:inline;">
                    @csrf
                    <button type="submit" class="btn btn-danger">Arsipkan</button>
                </form>
            @endif
        @endif
    </div>

    <table>
        <thead>
            <tr>
                <th style="width:5%;">#</th>
                <th style="width:45%;">Plan Activity</th>
                <th style="width:10%;">Satuan</th>
                <th style="width:10%;">Indikator</th>
                <th style="width:15%;">Target</th>
                @if ($showActions)
                    <th style="width:15%;">Aksi</th>
                @endif
            </tr>
        </thead>
        <tbody>
            @php $rowNumber = 0; @endphp
            @foreach ($appraisalYear->categories as $category)
                <tr class="category-row">
                    <td colspan="{{ $showActions ? 6 : 5 }}">
                        {{ $category->name }}
                    </td>
                </tr>
                @foreach ($category->kpis as $kpi)
                    @php $rowNumber++; @endphp
                    <tr>
                        <td>{{ $rowNumber }}</td>
                        <td>{{ $kpi->plan_activity }}</td>
                        <td>{{ $kpi->satuan }}</td>
                        <td>{{ $kpi->indikator }}</td>
                        <td>
                            @if ($kpi->target_month !== null)
                                {{ \App\Support\IndonesianMonth::numberToName($kpi->target_month) }}
                            @elseif ($kpi->target_number !== null)
                                {{ rtrim(rtrim((string) $kpi->target_number, '0'), '.') }}
                            @else
                                -
                            @endif
                        </td>
                        @if ($showActions)
                            <td>
                                @if ($isAdminUser)
                                    <a class="btn" href="{{ route('kpi.edit', [$appraisalYear->year, $kpi->id]) }}">Edit</a>
                                @endif
                                @if ($isSubmitterUser)
                                    <a class="btn" href="{{ route('approval.request.create', [$appraisalYear->year, $kpi->id]) }}">Ajukan perubahan</a>
                                @endif
                            </td>
                        @endif
                    </tr>
                @endforeach
            @endforeach
        </tbody>
    </table>
@endsection
