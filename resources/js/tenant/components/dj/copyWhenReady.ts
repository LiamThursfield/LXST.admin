/**
 * Copies text that has to be fetched first. Safari only allows copying straight after a click, so it's
 * given the promise rather than waiting for the text.
 */
export async function copyWhenReady(text: Promise<string>): Promise<void> {
    if (typeof ClipboardItem === 'undefined') {
        await navigator.clipboard.writeText(await text);

        return;
    }

    await navigator.clipboard.write([
        new ClipboardItem({
            'text/plain': text.then(
                (value) => new Blob([value], { type: 'text/plain' }),
            ),
        }),
    ]);
}
