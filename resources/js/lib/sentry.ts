import * as Sentry from '@sentry/vue';
import type { App } from 'vue';

/**
 * Sends the browser's errors, page-load traces, logs and session replays to Sentry.
 * Does nothing when VITE_SENTRY_DSN is empty, so a build without one sends nothing.
 */
export function initSentry(app: App): void {
    const dsn = import.meta.env.VITE_SENTRY_DSN as string | undefined;

    if (!dsn) {
        return;
    }

    // Release builds (`pnpm build:release`) are what production serves
    const isProduction = import.meta.env.MODE === 'release';

    Sentry.init({
        app,
        dsn,
        environment: isProduction ? 'production' : 'local',
        release:
            (import.meta.env.VITE_SENTRY_RELEASE as string | undefined) ||
            undefined,
        integrations: [
            Sentry.browserTracingIntegration(),
            // Replays mask all text and inputs and block media by default, so tenants' data stays out of them
            Sentry.replayIntegration(),
        ],
        enableLogs: true,
        // Every trace locally, so one is there to look at; a tenth in production
        tracesSampleRate: isProduction ? 0.1 : 1.0,
        replaysSessionSampleRate: isProduction ? 0.1 : 0,
        replaysOnErrorSampleRate: 1.0,
    });
}
