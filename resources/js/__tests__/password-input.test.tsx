import { renderToStaticMarkup } from 'react-dom/server';
import { describe, expect, it } from 'vitest';

import { PasswordInput } from '@/components/ui/password-input';

describe('PasswordInput', () => {
    it('hides the value by default and offers a labelled show button that never submits the form', () => {
        const html = renderToStaticMarkup(<PasswordInput id="password" name="password" defaultValue="secret" />);

        expect(html).toContain('type="password"');
        expect(html).toContain('type="button"');
        expect(html).toContain('aria-label="Show password"');
        expect(html).toContain('aria-pressed="false"');
    });
});
