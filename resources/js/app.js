// Analytics is independent of Shrang's existing page scripts.
import { startAnalytics } from './analytics';

void startAnalytics({
    token: document.querySelector('meta[name="shrang-analytics-project"]')?.content,
    host: document.querySelector('meta[name="shrang-analytics-host"]')?.content || 'https://us.i.posthog.com',
});
