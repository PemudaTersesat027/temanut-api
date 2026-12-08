<?php

namespace App\Console\Commands;

use App\Models\Post;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Log;

#[Signature('temanut:moderate-post {post_id} {state}')]
#[Description('Set a post visible or quarantined through trusted provisioning')]
class ModeratePost extends Command
{
    /**
     * Execute the console command.
     */
    public function handle(): int
    {
        $state = (string) $this->argument('state');
        if (! in_array($state, ['visible', 'quarantined'], true)) {
            $this->error('Invalid moderation state.');

            return self::FAILURE;
        }
        $post = Post::query()->where('public_id', (string) $this->argument('post_id'))->first();
        if (! $post) {
            $this->error('Post not found.');

            return self::FAILURE;
        }
        $post->forceFill(['moderation_state' => $state])->save();
        Log::notice('Post moderation updated.', ['post_id' => $post->public_id, 'state' => $state]);
        $this->info('Moderation state updated.');

        return self::SUCCESS;
    }
}
