// Analytics is independent of Shrang's existing page scripts.
import { startAnalytics } from './analytics';

void startAnalytics({
    token: import.meta.env.VITE_POSTHOG_PROJECT_TOKEN,
    host: import.meta.env.VITE_POSTHOG_HOST || 'https://us.i.posthog.com',
});
