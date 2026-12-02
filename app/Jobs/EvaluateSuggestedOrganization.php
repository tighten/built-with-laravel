<?php

namespace App\Jobs;

use App\Actions\RejectSuggestedOrganization;
use App\Enums\SuggestionStatus;
use App\Models\SuggestedOrganization;
use App\Notifications\OrganizationSuggested;
use Exception;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\Attributes\Backoff;
use Illuminate\Queue\Attributes\Tries;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Notification;
use RuntimeException;
use Throwable;

#[Tries(2)]
#[Backoff(30)]
class EvaluateSuggestedOrganization implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public function __construct(public SuggestedOrganization $suggested) {}

    public function handle(): void
    {
        if (! $this->suggested->ai_evaluation) {
            $metadata = $this->fetchPageMetadata($this->suggested->url);
            $evaluation = $this->callAnthropicApi($metadata);
            $this->suggested->update(['ai_evaluation' => $evaluation]);
        }

        $this->suggested->refresh();

        // When the AI is confident the submission is gibberish or bot spam,
        // auto-reject it and skip the Slack notification so the review channel
        // only sees submissions worth a human's attention.
        if ($this->suggested->status === SuggestionStatus::Unreviewed && $this->suggested->isAiFlaggedSpam()) {
            Log::info('Auto-rejecting suggested organization ' . $this->suggested->id . ' flagged as spam by AI evaluation.');

            (new RejectSuggestedOrganization)($this->suggested);

            return;
        }

        $this->notifySlack();
    }

    // Evaluation failed on every attempt; the exception has already been
    // reported, but the suggestion should still show up in Slack.
    public function failed(?Throwable $exception): void
    {
        $this->notifySlack();
    }

    private function notifySlack(): void
    {
        if (app()->environment('production', 'testing')) {
            Notification::route('slack', config('services.slack.notifications.channel'))
                ->notify(new OrganizationSuggested($this->suggested->fresh()));
        }
    }

    private function fetchPageMetadata(string $url): array
    {
        try {
            $response = Http::timeout(10)
                ->withUserAgent('Mozilla/5.0 (compatible; BuiltWithLaravel/1.0)')
                ->get($url);

            if ($response->failed()) {
                return ['fetch_error' => 'HTTP ' . $response->status()];
            }

            $html = $response->body();
        } catch (Exception $e) {
            return ['fetch_error' => $e->getMessage()];
        }

        $title = null;
        if (preg_match('/<title[^>]*>(.*?)<\/title>/si', $html, $m)) {
            $title = trim(html_entity_decode($m[1], ENT_QUOTES | ENT_HTML5, 'UTF-8'));
        }

        $metaDescription = null;
        if (preg_match('/<meta[^>]+name=["\']description["\'][^>]+content=["\'](.*?)["\']/si', $html, $m)) {
            $metaDescription = trim(html_entity_decode($m[1], ENT_QUOTES | ENT_HTML5, 'UTF-8'));
        } elseif (preg_match('/<meta[^>]+content=["\'](.*?)["\'][^>]+name=["\']description["\']/si', $html, $m)) {
            $metaDescription = trim(html_entity_decode($m[1], ENT_QUOTES | ENT_HTML5, 'UTF-8'));
        }

        $headline = null;
        if (preg_match('/<h1[^>]*>(.*?)<\/h1>/si', $html, $m)) {
            $headline = trim(strip_tags($m[1]));
        } elseif (preg_match('/<h2[^>]*>(.*?)<\/h2>/si', $html, $m)) {
            $headline = trim(strip_tags($m[1]));
        }

        return [
            'title' => $title,
            'meta_description' => $metaDescription,
            'headline' => $headline,
            'fetch_error' => null,
        ];
    }

    private function callAnthropicApi(array $metadata): array
    {
        $systemPrompt = <<<'SYSTEM'
You are a site evaluator for builtwithlaravel.com, a showcase of impressive sites and products built with the Laravel PHP framework.

## Editorial Guidelines

The goal of the showcase is to impress a non-developer audience: CEOs, CTOs, board members, Silicon Valley types. Visitors should think "wow, that runs on Laravel?"

**Ideal submissions:**
- Recognizable consumer apps with significant user bases
- Funded startups with clear market traction
- Large-scale B2B SaaS products
- Well-known products that would surprise people to learn they run on Laravel

**Reject or score low:**
- Agency sites, portfolios, or consulting firms
- Small developer utilities or dev tools
- Personal projects or hobby apps
- Niche tools with limited audiences
- Exception: tools so widely known that non-developers have heard of them (like Trello, Sentry, or Basecamp)

## Scoring Guide

- 9–10: Widely recognized, significant consumer or enterprise reach, boardroom-impressive
- 7–8: Real funded or high-traffic product with clear market presence
- 5–6: Legitimate but small, niche, or unclear scale — borderline
- 3–4: Developer tool, small SaaS, or agency — probably not
- 1–2: Agency site, personal project, tiny tool — clear no

## Traction and Evidence

Polished design and persuasive marketing copy are now trivially generated by AI, so they are NOT evidence of scale. Do not let a slick headline or meta description raise the score. Base the score on evidence of real traction.

The submitter is asked to describe the organization's traction (users, customers, revenue/MRR, funding, team size, notable customers, years in business) and to link press coverage or other public proof. They also state their relationship to the organization.

- Treat traction claims as unverified, especially from founders, employees, or contractors. Specific, plausible, checkable claims (named customers, a named funding round and investor, a concrete user count) are worth more than vague superlatives ("thousands of happy users", "fast-growing", "industry-leading").
- Links to reputable independent sources (established press, funding announcements, app store listings with large review counts, Wikipedia) are strong evidence. Links to the organization's own site, its blog, press-release wires, Product Hunt launches, or directories are weak evidence.
- Missing or vague traction information should cap the score at 5 unless you independently recognize the organization as widely known.
- Rate the overall evidence strength as "strong" (independent, verifiable signs of significant scale), "moderate" (specific and plausible but mostly self-reported), "weak" (vague, small, or only self-promotional), or "none".

## Spam / Gibberish Detection

Separately from scoring, decide whether this is spam: a definitively fake, gibberish, or bot-generated submission with no real product behind it. Signals of spam:

- The name, URL domain, or source/evidence fields are random character strings (e.g. "Ixqrdql LLC", "shedzsbtxp.com", "ZKBJUKeeFJMzVJDH")
- The suggester name or email looks machine-generated or deliberately obfuscated
- There is no identifiable product, service, or real company anywhere in the submission or fetched page metadata

Be conservative. Only set "spam" to true when you are highly confident the submission is gibberish or bot spam. A real but unimpressive site (an agency, a small dev tool, a personal project) is NOT spam — it should score low but have "spam" set to false so a human can review it. When in doubt, set "spam" to false.

## Response Format

Respond with ONLY a JSON object (no markdown, no code fences, no explanation) in this exact shape:

{
  "score": <1-10>,
  "classification": "<B2C app / B2B SaaS / marketplace / media / developer tool / agency / other>",
  "what_it_does": "<one sentence>",
  "target_audience": "<who uses this>",
  "scale_signals": "<what you can infer about traffic, funding, or user base>",
  "evidence_strength": "<strong / moderate / weak / none>",
  "rationale": "<2-3 sentences explaining the score>",
  "flags": ["<any concerns>"],
  "spam": <true or false>,
  "spam_reason": "<if spam, one sentence on why; otherwise empty string>"
}
SYSTEM;

        $technologies = is_array($this->suggested->technologies)
            ? implode(', ', $this->suggested->technologies)
            : ($this->suggested->technologies ?? '');

        $userMessage = "Evaluate this site submission for builtwithlaravel.com:\n\n";
        $userMessage .= "Name: {$this->suggested->name}\n";
        $userMessage .= "URL: {$this->suggested->url}\n";

        if ($this->suggested->public_source) {
            $userMessage .= "Public Source/Evidence: {$this->suggested->public_source}\n";
        }

        if ($technologies) {
            $userMessage .= "Technologies: {$technologies}\n";
        }

        if ($this->suggested->suggester_relationship) {
            $userMessage .= "Submitter's relationship to the organization: {$this->suggested->suggester_relationship->label()}\n";
        }

        $userMessage .= "\n--- Claimed Traction (self-reported, unverified) ---\n";
        $userMessage .= ($this->suggested->traction ?: '(none provided)') . "\n";

        if ($this->suggested->press_links) {
            $userMessage .= "\n--- Press / Public Proof Links ---\n";
            $userMessage .= implode("\n", $this->suggested->press_links) . "\n";
        }

        if (empty($metadata['fetch_error'])) {
            $userMessage .= "\n--- Page Metadata (fetched from the URL) ---\n";
            if ($metadata['title']) {
                $userMessage .= "Page Title: {$metadata['title']}\n";
            }
            if ($metadata['meta_description']) {
                $userMessage .= "Meta Description: {$metadata['meta_description']}\n";
            }
            if ($metadata['headline']) {
                $userMessage .= "Headline/Tagline: {$metadata['headline']}\n";
            }
        }

        $response = Http::withHeaders([
            'x-api-key' => config('services.anthropic.api_key'),
            'anthropic-version' => '2023-06-01',
        ])->timeout(30)->post('https://api.anthropic.com/v1/messages', [
            'model' => 'claude-sonnet-4-6',
            'max_tokens' => 1024,
            'system' => $systemPrompt,
            'messages' => [
                ['role' => 'user', 'content' => $userMessage],
            ],
        ]);

        $response->throw();

        $text = $response->json('content.0.text');

        $evaluation = json_decode($text, true);

        if (json_last_error() !== JSON_ERROR_NONE) {
            throw new RuntimeException('Failed to parse AI evaluation response as JSON: ' . $text);
        }

        return $evaluation;
    }
}
