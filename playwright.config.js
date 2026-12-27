import { defineConfig, devices } from '@playwright/test';

const ADDRESS = 'http://127.0.0.1:8199';
const DATABASE = 'storage/framework/testing/browser.sqlite';

/**
 * The browser tests run on a copy of the app with an empty database of its own, never on the one in .env. The test sign-in
 * they use does not exist in production.
 */
export default defineConfig({
    testDir: 'tests/browser',
    outputDir: 'storage/framework/testing/browser',
    workers: 1,
    forbidOnly: Boolean(process.env.CI),
    reporter: 'list',
    timeout: 45_000,
    expect: { timeout: 10_000 },
    use: {
        ...devices['Pixel 7'],
        baseURL: ADDRESS,
        locale: 'ar',
        timezoneId: 'Asia/Gaza',
        trace: 'retain-on-failure',
        // No map pictures or other outside addresses, so a test never fails because of somebody else's server
        launchOptions: { args: ['--host-resolver-rules=MAP * ~NOTFOUND, EXCLUDE 127.0.0.1'] },
    },
    webServer: {
        command: `rm -f ${DATABASE} && touch ${DATABASE} && php artisan migrate --force && php artisan serve --no-reload --port=8199`,
        url: `${ADDRESS}/api/health`,
        reuseExistingServer: false,
        env: {
            // Settings saved with config:cache would win over the ones below
            APP_CONFIG_CACHE: 'storage/framework/testing/no-saved-settings.php',
            APP_ENV: 'local',
            APP_URL: ADDRESS,
            CACHE_STORE: 'array',
            DB_CONNECTION: 'sqlite',
            DB_DATABASE: `${import.meta.dirname}/${DATABASE}`,
            DB_URL: '',
            QA_MODE: '1',
            QUEUE_CONNECTION: 'sync',
            SESSION_DRIVER: 'database',
        },
    },
});
