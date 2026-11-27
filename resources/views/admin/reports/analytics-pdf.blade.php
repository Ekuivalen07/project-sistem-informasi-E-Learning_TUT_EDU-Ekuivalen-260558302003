<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <title>TUT.EDU Analytics Report</title>

    <style>
        @page {
            margin: 32px 36px;
        }

        body {
            font-family: DejaVu Sans, sans-serif;
            font-size: 10px;
            color: #171717;
            background-color: #FFFFFF;
            line-height: 1.45;
        }

        .header {
            background-color: #1E45FB;
            color: #FFFFFF;
            padding: 20px 24px;
            border-radius: 10px;
            margin-bottom: 18px;
        }

        .header-badge {
            display: inline-block;
            background-color: #CDF22B;
            color: #171717;
            font-size: 8px;
            font-weight: bold;
            letter-spacing: 1px;
            text-transform: uppercase;
            padding: 3px 9px;
            border-radius: 99px;
            margin-bottom: 8px;
        }

        .header h1 {
            font-size: 20px;
            margin: 0 0 3px 0;
            letter-spacing: -0.3px;
        }

        .header p {
            margin: 0;
            font-size: 10px;
            color: #DBEAFE;
        }

        .meta-bar {
            width: 100%;
            border-collapse: collapse;
            margin-bottom: 18px;
            background-color: #F8FAFC;
            border: 1px solid #E2E8F0;
            border-radius: 8px;
        }

        .meta-bar td {
            padding: 9px 14px;
            font-size: 9.5px;
            color: #475569;
        }

        .meta-bar strong {
            color: #0F172A;
        }

        h2 {
            font-size: 12px;
            font-weight: bold;
            color: #0F172A;
            margin-top: 20px;
            margin-bottom: 10px;
            padding-bottom: 5px;
            border-bottom: 1.5px solid #E2E8F0;
        }

        .section-num {
            color: #1E45FB;
            margin-right: 4px;
        }

        .summary {
            width: 100%;
            border-collapse: separate;
            border-spacing: 8px 0;
            margin: 0 -8px;
        }

        .summary td {
            background-color: #FDFBF7;
            border: 1px solid #E2E8F0;
            border-radius: 8px;
            padding: 12px 14px;
            width: 25%;
            vertical-align: top;
        }

        .summary-label {
            font-size: 8.5px;
            text-transform: uppercase;
            letter-spacing: 0.6px;
            color: #64748B;
            font-weight: bold;
        }

        .summary-value {
            font-size: 19px;
            font-weight: bold;
            color: #1E45FB;
            margin-top: 5px;
        }

        .summary-value-ink {
            color: #0F172A;
        }

        table.data {
            width: 100%;
            border-collapse: collapse;
            margin-top: 6px;
            border: 1px solid #E2E8F0;
        }

        table.data th {
            background-color: #EEF2FF;
            color: #1E45FB;
            font-size: 9px;
            font-weight: bold;
            text-transform: uppercase;
            letter-spacing: 0.5px;
            padding: 9px 12px;
            text-align: left;
            border-bottom: 1.5px solid #CBD5E1;
        }

        table.data td {
            padding: 8px 12px;
            border-bottom: 1px solid #E2E8F0;
            color: #334155;
            font-size: 9.5px;
        }

        table.data tbody tr:nth-child(even) {
            background-color: #F8FAFC;
        }

        .num-col {
            text-align: right !important;
            font-weight: bold;
            color: #0F172A;
        }

        .footer {
            margin-top: 26px;
            border-top: 1px solid #E2E8F0;
            padding-top: 10px;
            font-size: 8px;
            color: #64748B;
            text-align: center;
        }
    </style>
</head>

<body>

    <div class="header">
        <span class="header-badge">Learn · Build · Share</span>
        <h1>TUT.EDU — Platform Analytics Report</h1>
        <p>Tech Up Training &amp; Education · Laporan Ringkasan Eksekutif</p>
    </div>

    <table class="meta-bar">
        <tr>
            <td><strong>Periode Analisis:</strong> {{ strtoupper($period) }}</td>
            <td style="text-align: right;"><strong>Tanggal Laporan:</strong> {{ $exportDate }}</td>
        </tr>
    </table>

    <h2><span class="section-num">01.</span> Ringkasan Platform</h2>

    <table class="summary">
        <tr>
            <td>
                <div class="summary-label">Total Pengguna</div>
                <div class="summary-value summary-value-ink">{{ $totalUsers }}</div>
            </td>
            <td>
                <div class="summary-label">Total Admin</div>
                <div class="summary-value summary-value-ink">{{ $totalAdmins }}</div>
            </td>
            <td>
                <div class="summary-label">Total Kelas</div>
                <div class="summary-value">{{ $totalCourses }}</div>
            </td>
            <td>
                <div class="summary-label">Total Enrollment</div>
                <div class="summary-value summary-value-ink">{{ $totalEnrollments }}</div>
            </td>
        </tr>
    </table>

    <h2><span class="section-num">02.</span> Distribusi Status Kelas</h2>

    <table class="data">
        <thead>
            <tr>
                <th>Status Kelas</th>
                <th class="num-col">Jumlah Kelas</th>
            </tr>
        </thead>
        <tbody>
            @foreach ($courseStatuses as $status => $total)
                <tr>
                    <td>{{ $status }}</td>
                    <td class="num-col">{{ $total }}</td>
                </tr>
            @endforeach
        </tbody>
    </table>

    <h2><span class="section-num">03.</span> Pertumbuhan Analytics</h2>

    <table class="data">
        <thead>
            <tr>
                <th>Periode</th>
                <th class="num-col">Pengguna Baru</th>
                <th class="num-col">Kelas Baru</th>
                <th class="num-col">Enrollment Baru</th>
            </tr>
        </thead>
        <tbody>
            @foreach ($growthData as $item)
                <tr>
                    <td>{{ $item['label'] }}</td>
                    <td class="num-col">{{ $item['users'] }}</td>
                    <td class="num-col">{{ $item['courses'] }}</td>
                    <td class="num-col">{{ $item['enrollments'] }}</td>
                </tr>
            @endforeach
        </tbody>
    </table>

    <div class="footer">
        TUT.EDU — Learn. Build. Share. &middot; Dokumen ini dibuat secara otomatis oleh sistem.
    </div>

</body>
</html>