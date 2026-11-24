<?php
// index.php - Homepage meoew
?>
<!DOCTYPE html>
<html lang="en" class="h-full antialiased">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>RedeemerHub — Holy Redeemer School of Kalookan</title>
  <!-- Google Font: Inter (matches next/font/google Inter in your layout.tsx) -->
  <link rel="preconnect" href="https://fonts.googleapis.com">
  <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
  <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&display=swap" rel="stylesheet">

  <!-- Tailwind -->
  <script src="https://cdn.tailwindcss.com"></script>
  <script>
    tailwind.config = {
      theme: {
        extend: {
          colors: {
            sidebar: '#021F42',
            primary: {
              DEFAULT: '#003F85',
              hover: '#002d61',
            },
            forest: {
              DEFAULT: '#4A7C44',
              hover: '#3d6538',
            },
            accent: '#45B411',
            logo: {
              green: '#478448',
              blue: '#74B9EC',
            },
            page: '#FAFAFA',
            card: '#FFFFFF',
            danger: '#991B1B',
            gray: {
              DEFAULT: '#6B7280',
            },
            status: {
              'green-bg': '#DCFCE7',
              'green-text': '#166534',
              'amber-bg': '#FEF3C7',
              'amber-text': '#92400E',
              'red-bg': '#FEE2E2',
              'red-text': '#991B1B',
            },
          },
          fontFamily: {
            sans: ['Inter', 'Arial', 'Helvetica', 'sans-serif'],
          },
        },
      },
    };
  </script>
  <style>
    body {
      background: #FAFAFA;
      color: #171717;
      font-family: 'Inter', Arial, Helvetica, sans-serif;
    }
  </style>
</head>
<body class="min-h-full flex flex-col">

<main class="min-h-screen bg-page">

  <!--TOP NAV-->
  <header class="flex items-center justify-between px-6 md:px-12 py-4 border-b-2 border-primary/40 bg-white">
    <div class="flex items-center gap-2.5">
      <div class="w-9 h-9 rounded-full overflow-hidden bg-gray-200 flex items-center justify-center shrink-0">
        <img
          src="images/hrsk_logo.png"
          alt="Holy Redeemer School of Kalookan logo"
          class="w-full h-full object-cover">
      </div>
      <!-- RedeemerHub logo: put your file at images/redeemerhub_logo.svg (or .png). If it's missing, the text shows instead. -->
      <img src="images/redeemerhub_logo.svg" alt="RedeemerHub" class="h-8 w-auto"
           onerror="if(!this.dataset.f){this.dataset.f=1;this.src='images/redeemerhub_logo.png';}else{this.remove();document.getElementById('brandText').classList.remove('hidden');}">
      <span id="brandText" class="hidden text-xl font-semibold text-primary">RedeemerHub</span>
    </div>
    <a href="login.php" class="bg-primary hover:bg-primary-hover text-white font-medium px-5 py-2 rounded-lg transition-colors">
      Sign In
    </a>
  </header>

  <!--HERO SECTION-->
  <section class="px-6 md:px-12 py-10 md:py-14">
    <div class="max-w-6xl mx-auto grid md:grid-cols-2 gap-10 items-stretch">
      <!-- Left: text content -->
      <div class="flex flex-col justify-center">
        <div class="inline-flex items-center gap-1.5 mb-4 rounded border border-forest/30 bg-forest/5 px-2.5 py-1 w-fit">
          <span class="w-1.5 h-1.5 rounded-full bg-forest"></span>
          <span class="text-xs font-semibold text-forest uppercase tracking-wide">
            Enrollment Open · S.Y. 2027-2028
          </span>
        </div>
        <h1 class="text-2xl md:text-3xl lg:text-4xl font-bold leading-snug mb-4 text-pretty">
          <span class="text-primary">Start Your Academic Journey at </span>
          <span class="text-forest">Holy Redeemer School of Kalookan</span>
        </h1>
        <p class="text-gray-600 text-base mb-6">
          Enroll online, pay your fees, and track your application — all in
          one place.
        </p>
        <div class="flex flex-wrap gap-3">
          <a href="signup.php" class="bg-primary hover:bg-primary-hover text-white font-medium px-5 py-2.5 rounded-lg transition-colors">
            Enroll Now
          </a>
          <button
            id="how-it-works-btn"
            class="border border-primary text-primary hover:bg-blue-50 font-medium px-5 py-2.5 rounded-lg transition-colors"
          >
            Learn How it Works
          </button>
        </div>
      </div>

      <!-- Right: hero image -->
      <!-- TODO: replace src with the actual school photo if you swap it later -->
      <div class="relative w-full h-full min-h-[280px] rounded-xl overflow-hidden bg-gray-200 shadow-xl">
        <img
          src="images/hrsk_front.jpg"
          alt="Holy Redeemer School of Kalookan"
          class="w-full h-full object-cover">
      </div>
    </div>
  </section>

  <!--HOW ENROLLMENT WORKS + WHAT WE OFFER (one continuous gradient)-->
  <section id="how-it-works" class="bg-gradient-to-b from-[#2E6BB0] via-[#1E5FA8] to-[#0d3a75] py-16 px-6 md:px-12">
    <div class="max-w-6xl mx-auto">
      <h2 class="text-2xl md:text-3xl font-bold text-white text-center mb-10">
        How Enrollment Works
      </h2>
      <div class="grid sm:grid-cols-2 lg:grid-cols-4 gap-5">

        <!-- Step 1 -->
        <div class="bg-card rounded-xl p-6 text-center shadow-xl hover:shadow-2xl transition-shadow">
          <div class="w-9 h-9 mx-auto mb-4 rounded-lg bg-blue-100 text-primary font-bold flex items-center justify-center">
            1
          </div>
          <h3 class="font-semibold text-gray-900 mb-2">
            Create an Account
          </h3>
          <p class="text-sm text-gray-600">Register using your email address to get started.</p>
        </div>

        <!-- Step 2 -->
        <div class="bg-card rounded-xl p-6 text-center shadow-xl hover:shadow-2xl transition-shadow">
          <div class="w-9 h-9 mx-auto mb-4 rounded-lg bg-blue-100 text-primary font-bold flex items-center justify-center">
            2
          </div>
          <h3 class="font-semibold text-gray-900 mb-2">
            Submit Documents
          </h3>
          <p class="text-sm text-gray-600">Fill out the registration form and submit requirements digitally.</p>
        </div>

        <!-- Step 3 -->
        <div class="bg-card rounded-xl p-6 text-center shadow-xl hover:shadow-2xl transition-shadow">
          <div class="w-9 h-9 mx-auto mb-4 rounded-lg bg-blue-100 text-primary font-bold flex items-center justify-center">
            3
          </div>
          <h3 class="font-semibold text-gray-900 mb-2">
            Application Review
          </h3>
          <p class="text-sm text-gray-600">Wait for the Admissions Office to approve your application.</p>
        </div>

        <!-- Step 4 -->
        <div class="bg-card rounded-xl p-6 text-center shadow-xl hover:shadow-2xl transition-shadow">
          <div class="w-9 h-9 mx-auto mb-4 rounded-lg bg-blue-100 text-primary font-bold flex items-center justify-center">
            4
          </div>
          <h3 class="font-semibold text-gray-900 mb-2">
            Pay Online
          </h3>
          <p class="text-sm text-gray-600">Settle your tuition fees online to complete enrollment.</p>
        </div>

      </div>

      <h2 class="text-2xl md:text-3xl font-bold text-white text-center mt-16 mb-10">
        What We Offer
      </h2>
      <div class="grid sm:grid-cols-3 gap-5">

        <!-- K-12 Program -->
        <div class="bg-card rounded-xl p-6 shadow-xl hover:shadow-2xl transition-shadow">
          <div class="flex items-center gap-3 mb-3">
            <div class="w-10 h-10 shrink-0 rounded-lg flex items-center justify-center bg-red-50 text-red-600">
              <svg viewBox="0 0 24 24" fill="none" class="w-5 h-5">
                <path d="M12 3 1 8l11 5 9-4.09V17h2V8L12 3Z" fill="currentColor" />
                <path d="M5 10.18v4.63c0 1.5 3.13 3.19 7 3.19s7-1.69 7-3.19v-4.63l-7 3.18-7-3.18Z" fill="currentColor" />
              </svg>
            </div>
            <h3 class="font-semibold text-gray-900">K-12 Program</h3>
          </div>
          <p class="text-sm text-gray-600">Kindergarten to Grade 12 education built on strong foundations.</p>
        </div>

        <!-- SHS Clusters -->
        <div class="bg-card rounded-xl p-6 shadow-xl hover:shadow-2xl transition-shadow">
          <div class="flex items-center gap-3 mb-3">
            <div class="w-10 h-10 shrink-0 rounded-lg flex items-center justify-center bg-orange-50 text-orange-600">
              <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" class="w-5 h-5">
                <circle cx="12" cy="12" r="9" />
                <path d="m15 9-3 6-3-6 6 0Z" stroke-linejoin="round" />
              </svg>
            </div>
            <h3 class="font-semibold text-gray-900">SHS Clusters</h3>
          </div>
          <p class="text-sm text-gray-600">Five clusters to choose from: Edu-Bus-Tec, Edu-Soc-Tec, Edu-TVL, Edu-Sci-Tec and Edu-Eng-Tec. A short career interview helps place each student.</p>
        </div>

        <!-- Holistic Development -->
        <div class="bg-card rounded-xl p-6 shadow-xl hover:shadow-2xl transition-shadow">
          <div class="flex items-center gap-3 mb-3">
            <div class="w-10 h-10 shrink-0 rounded-lg flex items-center justify-center bg-pink-50 text-pink-600">
              <svg viewBox="0 0 24 24" fill="currentColor" class="w-5 h-5">
                <path d="M12 21s-7-4.35-9.5-8.5C.5 8.5 2.5 5 6 5c2 0 3.5 1 4.5 2.5C11.5 6 13 5 15 5c3.5 0 5.5 3.5 3.5 7.5C19 16.65 12 21 12 21Z" />
              </svg>
            </div>
            <h3 class="font-semibold text-gray-900">Holistic Development</h3>
          </div>
          <p class="text-sm text-gray-600">We build character and support growth inside and outside the classroom.</p>
        </div>

      </div>
    </div>
  </section>

  <!--READY TO GET STARTED-->
  <section class="py-20 px-6 md:px-12 text-center">
    <div class="inline-flex items-center gap-2 mb-5 rounded-md bg-forest/10 px-3 py-1.5">
      <span class="w-1.5 h-1.5 rounded-full bg-forest"></span>
      <span class="text-sm font-semibold text-forest">
        Enrollment Open · January 15 – May 15, 2027
      </span>
    </div>
    <h2 class="text-3xl md:text-4xl font-bold text-gray-900 mb-5">
      Ready to Get Started?
    </h2>
    <p class="text-gray-600 text-base md:text-lg mb-8 max-w-2xl mx-auto leading-relaxed">
      Create your account today and complete your enrollment from home.
      <br>
      For assistance, contact
      <a href="mailto:hrsk90@gmail.com" class="text-primary underline">
        hrsk90@gmail.com
      </a>
    </p>
    <a href="signup.php" class="bg-primary hover:bg-primary-hover text-white font-medium px-8 py-3.5 rounded-lg transition-colors text-lg">
      Create an Account
    </a>
    <p class="text-sm text-gray-500 mt-5">
      Already have an account?
      <a href="login.php" class="text-primary underline">
        Sign in here
      </a>
    </p>
  </section>

  <!--FOOTER-->
  <footer class="bg-[#0d3a75] text-gray-300 px-6 md:px-12 py-6">
    <div class="max-w-6xl mx-auto grid grid-cols-1 md:grid-cols-[1.4fr_2fr] gap-3 md:gap-6 items-center text-sm text-center md:text-left">

      <!-- Column 1: logo + school name -->
      <div class="flex items-center justify-center md:justify-start gap-2.5">
        <div class="w-8 h-8 rounded-full overflow-hidden bg-white/10 flex items-center justify-center shrink-0">
          <img
            src="images/hrsk_logo.png"
            alt="Holy Redeemer School of Kalookan logo"
            class="w-full h-full object-cover">
        </div>
        <span class="text-gray-200 font-medium">
          Holy Redeemer School of Kalookan, Inc. • RedeemerHub
        </span>
      </div>

      <!-- Column 2: two fixed rows, always right-aligned -->
      <div class="flex flex-col items-center md:items-end gap-1.5 w-full">

        <!-- Row 1: address + phone -->
        <div class="flex flex-wrap items-center justify-center md:justify-end gap-5 w-full">
          <a href="https://www.google.com/maps/place/Holy+Redeemer+School+of+Kalookan,+Inc./@14.7450712,121.0410291,19.75z/data=!4m6!3m5!1s0x3397b1ac10d51643:0x8926be568fb60dfb!8m2!3d14.7450658!4d121.040934!16s%2Fg%2F11ykqk9gd_?entry=ttu&g_ep=EgoyMDI2MDcxNS4wIKXMDSoASAFQAw%3D%3D"
             target="_blank"
             rel="noopener noreferrer"
             class="flex items-center gap-1.5 text-gray-300 hover:text-white transition-colors">
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" class="w-4 h-4 shrink-0 text-gray-400">
              <path d="M20 10c0 6-8 12-8 12s-8-6-8-12a8 8 0 0 1 16 0Z" stroke-linecap="round" stroke-linejoin="round" />
              <circle cx="12" cy="10" r="3" stroke-linecap="round" stroke-linejoin="round" />
            </svg>
            <span>Franville 5 Subd, Lot 7 Ipil St, Caloocan, 1400 Metro Manila</span>
          </a>
          <div class="flex items-center gap-1.5 text-gray-300">
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" class="w-4 h-4 shrink-0 text-gray-400">
              <path d="M22 16.92v3a2 2 0 0 1-2.18 2 19.79 19.79 0 0 1-8.63-3.07 19.5 19.5 0 0 1-6-6 19.79 19.79 0 0 1-3.07-8.67A2 2 0 0 1 4.11 2h3a2 2 0 0 1 2 1.72c.127.96.362 1.903.7 2.81a2 2 0 0 1-.45 2.11L8.09 9.91a16 16 0 0 0 6 6l1.27-1.27a2 2 0 0 1 2.11-.45c.907.338 1.85.573 2.81.7A2 2 0 0 1 22 16.92Z" stroke-linecap="round" stroke-linejoin="round" />
            </svg>
            <a href="tel:273406933" class="hover:text-white transition-colors">
              273406933
            </a>
          </div>
        </div>

        <!-- Row 2: email + facebook -->
        <div class="flex flex-wrap items-center justify-center md:justify-end gap-5 w-full">
          <div class="flex items-center gap-1.5 text-gray-300">
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" class="w-4 h-4 shrink-0 text-gray-400">
              <rect x="2" y="4" width="20" height="16" rx="2" stroke-linecap="round" stroke-linejoin="round" />
              <path d="m22 6-10 7L2 6" stroke-linecap="round" stroke-linejoin="round" />
            </svg>
            <a href="mailto:hrski90@gmail.com" class="hover:text-white transition-colors">
              hrski90@gmail.com
            </a>
          </div>
          <a href="https://www.facebook.com/HRSKRedeemers"
             target="_blank"
             rel="noopener noreferrer"
             class="flex items-center gap-1.5 text-gray-300 hover:text-white transition-colors">
            <svg viewBox="0 0 24 24" fill="currentColor" class="w-4 h-4 shrink-0 text-gray-400">
              <path d="M22 12a10 10 0 1 0-11.56 9.88v-6.99H7.9V12h2.54V9.8c0-2.5 1.49-3.89 3.78-3.89 1.1 0 2.24.2 2.24.2v2.46h-1.26c-1.24 0-1.63.77-1.63 1.56V12h2.78l-.44 2.89h-2.34v6.99A10 10 0 0 0 22 12Z" />
            </svg>
            Facebook
          </a>
        </div>

      </div>
    </div>
  </footer>

</main>

<script>
  document.getElementById('how-it-works-btn').addEventListener('click', function () {
    document.getElementById('how-it-works').scrollIntoView({ behavior: 'smooth' });
  });
</script>

</body>
</html>