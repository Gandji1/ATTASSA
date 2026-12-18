import defaultTheme from 'tailwindcss/defaultTheme';

/** @type {import('tailwindcss').Config} */
export default {
    content: [
        './vendor/laravel/framework/src/Illuminate/Pagination/resources/views/*.blade.php',
        './storage/framework/views/*.php',
        './resources/views/**/*.blade.php',
        './resources/js/**/*.js',
    ],

    theme: {
        extend: {
            colors: {
                primary:  'var(--c-primary)',
                accent:   'var(--c-accent)',
                success:  'var(--c-success)',
                warning:  'var(--c-warning)',
                danger:   'var(--c-danger)',
                card:     'var(--c-card)',
                bg:       'var(--c-bg)',
                border:   'var(--c-border)',
                hover:    'var(--c-hover)',
                muted:    'var(--c-muted)',
                ink:      'var(--c-text)',
                // Backward compat
                surface:  'var(--c-bg)',
            },

            fontFamily: {
                sans:  ['Inter Variable', 'Inter', 'Plus Jakarta Sans Variable', 'Plus Jakarta Sans', ...defaultTheme.fontFamily.sans],
                brand: ['Plus Jakarta Sans Variable', 'Plus Jakarta Sans', 'Inter Variable', 'Inter', ...defaultTheme.fontFamily.sans],
            },

            borderRadius: {
                DEFAULT: 'var(--r-md)',
                sm:  'var(--r-sm)',
                md:  'var(--r-md)',
                lg:  'var(--r-lg)',
                xl:  'var(--r-xl)',
                '2xl':'var(--r-2xl)',
                card: 'var(--r-xl)',
            },

            boxShadow: {
                sm:          'var(--shadow-sm)',
                DEFAULT:     'var(--shadow-md)',
                md:          'var(--shadow-md)',
                lg:          'var(--shadow-lg)',
                xl:          'var(--shadow-xl)',
                card:        'var(--shadow-card)',
                'card-hover':'var(--shadow-card-h)',
                modal:       'var(--shadow-modal)',
                dropdown:    'var(--shadow-dropdown)',
            },

            transitionTimingFunction: {
                smooth: 'cubic-bezier(.4,0,.2,1)',
                spring: 'cubic-bezier(.22,.68,0,1.2)',
            },

            transitionDuration: {
                fast:   '100ms',
                base:   '150ms',
                slow:   '250ms',
                theme:  '350ms',
            },

            spacing: {
                navbar: 'var(--navbar-h)',
            },

            height: {
                navbar: 'var(--navbar-h)',
            },

            animation: {
                'fade-in':    'fadeIn 0.2s ease-out',
                'slide-up':   'slideUp 0.25s ease-out',
                'slide-down': 'slideDown 0.25s ease-out',
                'scale-in':   'scaleIn 0.2s cubic-bezier(.22,.68,0,1.2)',
                'spin-fast':  'spin 0.5s linear infinite',
                'float':      'float 3s ease-in-out infinite',
                'heartbeat':  'heartbeat 0.9s ease-in-out',
                'notif-pop':  'notifPop 0.4s cubic-bezier(.22,.68,0,1.2)',
                'shimmer':    'shimmer 1.5s ease-in-out infinite',
            },

            keyframes: {
                fadeIn:    { from:{opacity:'0'},            to:{opacity:'1'} },
                slideUp:   { from:{opacity:'0',transform:'translateY(12px)'}, to:{opacity:'1',transform:'translateY(0)'} },
                slideDown: { from:{opacity:'0',transform:'translateY(-12px)'},to:{opacity:'1',transform:'translateY(0)'} },
                scaleIn:   { from:{opacity:'0',transform:'scale(.92)'},       to:{opacity:'1',transform:'scale(1)'} },
                float:     { '0%,100%':{transform:'translateY(0)'},'50%':{transform:'translateY(-8px)'} },
                heartbeat: { '0%,100%':{transform:'scale(1)'},'14%':{transform:'scale(1.3)'},'28%':{transform:'scale(1)'},'42%':{transform:'scale(1.3)'} },
                notifPop:  { '0%':{transform:'scale(0)'},'60%':{transform:'scale(1.15)'},'100%':{transform:'scale(1)'} },
                shimmer:   { '0%':{backgroundPosition:'100% 50%'},'100%':{backgroundPosition:'0% 50%'} },
            },

            screens: {
                xs: '480px',
            },

            zIndex: {
                navbar:   '100',
                sidebar:  '90',
                dropdown: '50',
                modal:    '200',
                toast:    '9999',
            },

            aspectRatio: {
                story: '9/16',
                reel:  '9/16',
            },
        },
    },

    plugins: [
        require('@tailwindcss/forms')({ strategy: 'class' }),
        require('@tailwindcss/typography'),
        require('@tailwindcss/line-clamp'),
        require('@tailwindcss/aspect-ratio'),
    ],
};
