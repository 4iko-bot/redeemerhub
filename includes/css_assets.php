<!-- all css = theme, color, font, etc. -->

<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">

<link rel="preconnect" href="https://fonts.googleapis.com">
<link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
<link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&display=swap" rel="stylesheet">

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
            'blue-bg': '#DBEAFE',
            'blue-text': '#1E40AF',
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
  :root {
    --color-sidebar: #021F42;
  }

  body {
    background: #FAFAFA;
    color: #171717;
    font-family: 'Inter', Arial, Helvetica, sans-serif;
  }
</style>