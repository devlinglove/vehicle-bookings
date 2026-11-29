<?php

use Framework\Session;

// Admins and customers get different themes. Every page's existing `blue-*`
// and `navy-*` classes are re-pointed at the theme's accent colours here,
// so no individual view has to change.
$isAdmin = Session::has('admin');

$accent = $isAdmin
  // Admin: classic blue
  ? [
      50 => '#EFF6FF', 100 => '#DBEAFE', 200 => '#BFDBFE', 300 => '#93C5FD', 400 => '#60A5FA',
      500 => '#3B82F6', 600 => '#2563EB', 700 => '#1D4ED8', 800 => '#1E40AF', 900 => '#1E3A8A', 950 => '#172554',
    ]
  // Customer: fresh teal
  : [
      50 => '#F0FDFA', 100 => '#CCFBF1', 200 => '#99F6E4', 300 => '#5EEAD4', 400 => '#2DD4BF',
      500 => '#14B8A6', 600 => '#0D9488', 700 => '#0F766E', 800 => '#115E59', 900 => '#134E4A', 950 => '#042F2E',
    ];

$navy = $isAdmin
  ? [50 => '#EEF4FB', 100 => '#D6E4F5', 600 => '#0B5299', 700 => '#0A4785', 900 => '#06294D']
  : [50 => $accent[50], 100 => $accent[100], 600 => $accent[700], 700 => $accent[800], 900 => $accent[950]];
?>
<!DOCTYPE html>
<html lang="en">

<head>
  <meta charset="UTF-8" />
  <meta http-equiv="X-UA-Compatible" content="IE=edge" />
  <meta name="viewport" content="width=device-width, initial-scale=1.0" />
  <link rel="preconnect" href="https://fonts.googleapis.com" />
  <link href="https://fonts.googleapis.com/css2?family=Manrope:wght@400;500;600;700;800&display=swap" rel="stylesheet" />
  <script src="https://cdn.tailwindcss.com"></script>

  <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.7.2/css/fontawesome.min.css">
  <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.7.2/css/solid.min.css">

  <title><?= $isAdmin ? 'Admin · ' : '' ?>Safar · Bus Bookings</title>
  <script>
    tailwind.config = {
      theme: {
        extend: {
          fontFamily: { sans: ['Manrope', 'system-ui', 'sans-serif'] },
          colors: {
            blue: <?= json_encode($accent) ?>,
            navy: <?= json_encode($navy) ?>,
            rose: { 50: '#FFF0F7', 400: '#F45BA6', 500: '#E8459A' },
          },
        },
      },
    };
  </script>

  <style>
    html { scroll-behavior: smooth; }
    .scrollbar-thin::-webkit-scrollbar { width: 6px; }
    .scrollbar-thin::-webkit-scrollbar-thumb { background: rgba(148, 163, 184, .35); border-radius: 9999px; }
    @media print {
      #appSidebar, #appTopbar, #appFooter, #sidebarBackdrop { display: none !important; }
      #appMain { margin: 0 !important; }
    }
  </style>
</head>

<body class="min-h-screen bg-slate-50 text-slate-800 antialiased">
