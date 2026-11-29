// @ts-check

const date = new Date();
const buildDate = date.toUTCString();

/**
 * @type {import('next').NextConfig}
 */
module.exports = {
    experimental: {
        middlewareClientMaxBodySize: '100mb',
        serverActions: {
            bodySizeLimit: '100mb',
        },
    },
    allowedDevOrigins: ['*.localtest.me', '*.ivy.buzzingpixel.com', '*.clu.buzzingpixel.com'],
    devIndicators: false,
    env: {
        BUILD_YEAR: date.getFullYear().toString(),
        BUILD_DATE: buildDate,
    },
    publicRuntimeConfig: {
    },
    serverRuntimeConfig: {
    },
    eslint: {
        ignoreDuringBuilds: true,
    },
    output: 'standalone',
    poweredByHeader: false,
    reactStrictMode: true,
    async redirects () {
        return [
            {
                source: '/cms/:path*',
                destination: '/admin',
                permanent: true,
            },
            {
                source: '/talent-show',
                destination: 'https://docs.google.com/spreadsheets/d/14vULuTl1ikyzzz4mtK6Hb9j3flG7X_hsCHKil-CAIMg/edit?usp=sharing',
                permanent: true,
            },
            {
                source: '/sms',
                destination: '/media/messages/series/a-theological-interpretation-of-american-history',
                permanent: true,
            },
            {
                source: '/pyles',
                destination: 'https://www.gofundme.com/f/help-for-the-pyle-family-house-fire-recovery',
                permanent: true,
            },
            {
                source: '/prayer-list',
                destination: 'https://docs.google.com/document/d/1dGsAepCpPRJXqvwL0LrUpX8GfWbeiQwuUmN18SgV5MA/edit',
                permanent: true,
            },
            {
                source: '/pancakes',
                destination: 'https://docs.google.com/document/d/1yTjgLJdZOl6JYwmMd_nEChJCTx442uKvpH1pXCRT2zs/edit?usp=sharing',
                permanent: true,
            },
            {
                source: '/media/galleries/twelfth-night-january-2020',
                destination: '/media/galleries/twelfth-night-january-2021',
                permanent: true,
            },
            {
                source: '/blake-purcell',
                destination: 'https://www.facebook.com/tjdraper/posts/10161630527683682',
                permanent: true,
            },
        ];
    },
    async rewrites () {
        return [
            // Serve Let's Encrypt HTTP-01 challenges from the certbot webroot
            // via a route handler (see app/acme-challenge/route.ts) so cert
            // renewals keep working once the nginx proxy is removed.
            {
                source: '/.well-known/acme-challenge/:token',
                destination: '/acme-challenge/:token',
            },
        ];
    },
};
