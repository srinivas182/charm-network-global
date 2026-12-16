/**
 * The same check as App\Domain\Security\PhoneNumber::normalise on the server, so a mistyped number
 * is caught before the form is sent (test observation). The server still checks it too.
 */
export function normalisePhone(input: string): string | null {
    const hasPlus = input.trim().startsWith('+');
    let digits = input.replace(/\D+/g, '');
    if (/[^\d\s()+.-]/.test(input.trim())) return null;
    if (!hasPlus) {
        if (digits.length === 10) digits = '1' + digits;
        else if (!(digits.length === 11 && digits[0] === '1')) return null;
    }
    return /^[1-9]\d{7,14}$/.test(digits) ? '+' + digits : null;
}
