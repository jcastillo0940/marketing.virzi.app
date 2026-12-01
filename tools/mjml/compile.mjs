import mjml2html from 'mjml';

const MAX_INPUT_BYTES = 150_000;
let input = '';

for await (const chunk of process.stdin) {
    input += chunk;
    if (Buffer.byteLength(input, 'utf8') > MAX_INPUT_BYTES) {
        process.stderr.write('input_too_large');
        process.exit(2);
    }
}

try {
    const request = JSON.parse(input);
    const result = await mjml2html(request.source, {
        validationLevel: 'strict',
        ignoreIncludes: true,
        fonts: {},
        minify: false,
        keepComments: true,
    });

    if (Buffer.byteLength(result.html, 'utf8') > 1_000_000) {
        process.stderr.write('output_too_large');
        process.exit(2);
    }

    process.stdout.write(JSON.stringify({ html: result.html }));
} catch {
    process.stderr.write('compile_failed');
    process.exit(1);
}
