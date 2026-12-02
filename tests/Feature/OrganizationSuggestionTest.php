<?php

use App\Enums\SuggesterRelationship;
use App\Jobs\EvaluateSuggestedOrganization;
use App\Models\SuggestedOrganization;
use Illuminate\Support\Facades\Bus;

it('saves a suggested organization', function () {
    Bus::fake([EvaluateSuggestedOrganization::class]);

    $input = [
        'name' => 'My Best Organization',
        'url' => 'https://mybest.com',
        'public_source' => 'They told everyone',
        'private_source' => 'They whispered it to me',
        'sites' => "http://one.com/\nhttp://two.com/",
        'technologies' => ['react', 'vue'],
        'traction' => 'About 40k monthly active users and $80k MRR, raised a $5M seed in 2024.',
        'press_links' => "https://techcrunch.com/one\nhttps://theverge.com/two",
        'suggester_name' => 'Phil',
        'suggester_email' => 'phil@ideas.com',
        'suggester_relationship' => 'founder',
    ];

    $response = $this->post(route('suggestions.store'), $input);

    expect(SuggestedOrganization::count())->toBe(1);

    $so = SuggestedOrganization::first();

    foreach ($input as $name => $value) {
        if ($name === 'sites') {
            $value = ['http://one.com/', 'http://two.com/'];
        }

        if ($name === 'press_links') {
            $value = ['https://techcrunch.com/one', 'https://theverge.com/two'];
        }

        if ($name === 'suggester_relationship') {
            $value = SuggesterRelationship::Founder;
        }

        expect($so->$name)->toBe($value);
    }

    // @todo assert more
});

it('dispatches the evaluation job', function () {
    Bus::fake([EvaluateSuggestedOrganization::class]);

    $input = [
        'name' => 'My Best Organization',
        'url' => 'https://mybest.com',
        'public_source' => 'They told everyone',
        'private_source' => 'They whispered it to me',
        'sites' => "http://one.com/\nhttp://two.com/",
        'technologies' => ['react', 'vue'],
        'traction' => 'About 40k monthly active users and $80k MRR, raised a $5M seed in 2024.',
        'press_links' => "https://techcrunch.com/one\nhttps://theverge.com/two",
        'suggester_name' => 'Phil',
        'suggester_email' => 'phil@ideas.com',
        'suggester_relationship' => 'founder',
    ];

    $this->post(route('suggestions.store'), $input);

    Bus::assertDispatched(EvaluateSuggestedOrganization::class);
});

it('requires traction details and a relationship', function () {
    Bus::fake([EvaluateSuggestedOrganization::class]);

    $this->post(route('suggestions.store'), [
        'name' => 'My Best Organization',
        'url' => 'https://mybest.com',
        'traction' => 'Lots of users',
        'suggester_name' => 'Phil',
        'suggester_email' => 'phil@ideas.com',
        'suggester_relationship' => 'best-friend',
    ])->assertSessionHasErrors(['traction', 'suggester_relationship']);

    expect(SuggestedOrganization::count())->toBe(0);
});
