<?php

namespace App\Http\Controllers;

use App\Domain\Campaigns\MjmlCompiler;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use stdClass;

class NewsletterTemplateController extends Controller
{
    public function store(Request $request, MjmlCompiler $mjml): RedirectResponse
    {
        $id = DB::table('newsletter_templates')->insertGetId([
            ...$this->fields($request, $mjml),
            'author_id' => $request->user()?->getAuthIdentifier(),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        DB::table('audit_logs')->insert([
            'actor_id' => $request->user()?->getAuthIdentifier(),
            'action' => 'newsletter_template.created',
            'subject_type' => 'newsletter_template',
            'subject_id' => $id,
            'created_at' => now(),
        ]);

        return to_route('newsletters.index');
    }

    public function update(Request $request, int $template, MjmlCompiler $mjml): RedirectResponse
    {
        DB::transaction(function () use ($request, $template, $mjml): void {
            $this->findForUpdate($template);
            DB::table('newsletter_templates')->where('id', $template)
                ->update([...$this->fields($request, $mjml), 'updated_at' => now()]);
            DB::table('audit_logs')->insert([
                'actor_id' => $request->user()?->getAuthIdentifier(),
                'action' => 'newsletter_template.updated',
                'subject_type' => 'newsletter_template',
                'subject_id' => $template,
                'created_at' => now(),
            ]);
        });

        return to_route('newsletters.index');
    }

    public function destroy(Request $request, int $template): RedirectResponse
    {
        DB::transaction(function () use ($request, $template): void {
            $this->findForUpdate($template);
            DB::table('newsletter_templates')->where('id', $template)->delete();
            DB::table('audit_logs')->insert([
                'actor_id' => $request->user()?->getAuthIdentifier(),
                'action' => 'newsletter_template.deleted',
                'subject_type' => 'newsletter_template',
                'subject_id' => $template,
                'created_at' => now(),
            ]);
        });

        return to_route('newsletters.index');
    }

    public function apply(Request $request, int $template, int $newsletter): RedirectResponse
    {
        $source = $this->find($template);
        DB::transaction(function () use ($request, $source, $newsletter, $template): void {
            $draft = DB::table('newsletters')->where('id', $newsletter)->lockForUpdate()->first();
            abort_if($draft === null, 404);
            if (DB::table('newsletter_runs')->where('newsletter_id', $newsletter)
                ->whereIn('status', ['approved', 'scheduled', 'queued', 'paused'])->exists()) {
                throw ValidationException::withMessages([
                    'campaign' => 'No se puede cambiar el contenido mientras hay una ejecución activa. Cancélala primero.',
                ]);
            }

            DB::table('newsletters')->where('id', $newsletter)->update([
                'subject' => $source->subject,
                'preheader' => $source->preheader,
                'heading' => $source->heading,
                'body' => $source->body,
                'content_blocks' => $source->content_blocks,
                'mjml_source' => $source->mjml_source,
                'compiled_html' => $source->compiled_html,
                'plain_text' => $source->plain_text,
                'link_url' => $source->link_url,
                'link_label' => $source->link_label,
                'updated_at' => now(),
            ]);
            DB::table('audit_logs')->insert([
                'actor_id' => $request->user()?->getAuthIdentifier(),
                'action' => 'newsletter_template.applied',
                'subject_type' => 'newsletter',
                'subject_id' => $newsletter,
                'properties' => json_encode(['template_id' => $template], JSON_THROW_ON_ERROR),
                'created_at' => now(),
            ]);
        });

        return to_route('newsletters.show', $newsletter);
    }

    /** @return array<string, mixed> */
    private function fields(Request $request, MjmlCompiler $mjml): array
    {
        $values = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'subject' => ['required', 'string', 'max:150', 'not_regex:/[\x00-\x1f\x7f]/'],
            'preheader' => ['nullable', 'string', 'max:180', 'not_regex:/[\x00-\x1f\x7f]/'],
            'heading' => ['required_without:mjml_source', 'nullable', 'string', 'max:160'],
            'body' => ['required_without:mjml_source', 'nullable', 'string', 'max:12000'],
            'mjml_source' => ['nullable', 'string', 'max:150000'],
            'link_url' => ['nullable', 'required_with:link_label', 'string', 'url:https', 'max:2048'],
            'link_label' => ['nullable', 'required_with:link_url', 'string', 'max:80'],
            'content_blocks' => ['nullable', 'array', 'max:30'],
            'content_blocks.*' => ['required', 'array:type,text,src,alt,height'],
            'content_blocks.*.type' => ['required', 'string', Rule::in(['heading', 'paragraph', 'image', 'divider', 'spacer'])],
            'content_blocks.*.text' => ['required_if:content_blocks.*.type,heading,paragraph', 'nullable', 'string', 'max:3000'],
            'content_blocks.*.src' => ['required_if:content_blocks.*.type,image', 'nullable', 'url:https', 'max:2048'],
            'content_blocks.*.alt' => ['required_if:content_blocks.*.type,image', 'nullable', 'string', 'max:250'],
            'content_blocks.*.height' => ['required_if:content_blocks.*.type,spacer', 'nullable', 'integer', 'min:8', 'max:64'],
        ]);

        if (filled($values['mjml_source'] ?? null)) {
            $compiled = $mjml->compile($values['mjml_source']);
            $values['compiled_html'] = $compiled['html'];
            $values['plain_text'] = $compiled['text'];
            $values['content_blocks'] = null;
            $values['heading'] = '';
            $values['body'] = '';
        } else {
            if (array_key_exists('mjml_source', $values)) {
                $values['mjml_source'] = null;
                $values['compiled_html'] = null;
                $values['plain_text'] = null;
            }
            $values['heading'] ??= '';
            $values['body'] ??= '';
        }

        if (array_key_exists('content_blocks', $values)) {
            $values['content_blocks'] = $values['content_blocks'] === null ? null
                : json_encode($values['content_blocks'], JSON_THROW_ON_ERROR);
        }

        return $values;
    }

    private function find(int $id): stdClass
    {
        $template = DB::table('newsletter_templates')->where('id', $id)->first();
        abort_if($template === null, 404);

        return $template;
    }

    private function findForUpdate(int $id): stdClass
    {
        $template = DB::table('newsletter_templates')->where('id', $id)->lockForUpdate()->first();
        abort_if($template === null, 404);

        return $template;
    }
}
