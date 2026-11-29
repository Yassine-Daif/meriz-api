<?php

namespace Tests\Feature\Comments;

use App\Models\Document;
use App\Models\Group;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class CommentAnchorTest extends TestCase
{
    use RefreshDatabase;

    private function groupDocument(): array
    {
        $owner = User::factory()->create();
        $member = User::factory()->create();
        $group = Group::factory()->create(['creator_id' => $owner->id]);
        $group->members()->attach($member->id);
        $document = Document::factory()->for($owner)->create(['group_id' => $group->id]);

        return [$owner, $member, $document];
    }

    public function test_an_anchored_bubble_is_stored_and_read_back(): void
    {
        [$owner, , $document] = $this->groupDocument();
        Sanctum::actingAs($owner);
        $url = "/api/documents/{$document->id}/comments";

        $this->postJson($url, [
            'body' => 'Clé à revoir', 'position_x' => 140, 'position_y' => 90,
            'anchor_id' => 'ent-client', 'anchor_dx' => 40, 'anchor_dy' => -10,
        ])->assertCreated()
            ->assertJsonPath('data.position', ['x' => 140, 'y' => 90])
            ->assertJsonPath('data.anchor', ['id' => 'ent-client', 'dx' => 40, 'dy' => -10]);

        $this->getJson($url)->assertOk()->assertJsonPath('data.0.anchor.id', 'ent-client');
    }

    public function test_an_older_client_still_writes_free_bubbles_and_general_comments(): void
    {
        [$owner, , $document] = $this->groupDocument();
        Sanctum::actingAs($owner);
        $url = "/api/documents/{$document->id}/comments";

        $this->postJson($url, ['body' => 'Ici', 'position_x' => 1, 'position_y' => 2])
            ->assertCreated()->assertJsonPath('data.anchor', null);
        $this->postJson($url, ['body' => 'En général'])
            ->assertCreated()->assertJsonPath('data.anchor', null)->assertJsonPath('data.position', null);
    }

    public function test_an_anchor_needs_a_position_an_offset_and_a_valid_id(): void
    {
        [$owner, , $document] = $this->groupDocument();
        Sanctum::actingAs($owner);
        $url = "/api/documents/{$document->id}/comments";
        $parent = $this->postJson($url, ['body' => 'Racine', 'position_x' => 0, 'position_y' => 0])->json('data.id');

        $invalid = [
            ['anchor_id' => 'ent', 'anchor_dx' => 1, 'anchor_dy' => 1],
            ['position_x' => 0, 'position_y' => 0, 'anchor_id' => 'ent'],
            ['position_x' => 0, 'position_y' => 0, 'anchor_dx' => 1, 'anchor_dy' => 1],
            ['position_x' => 0, 'position_y' => 0, 'anchor_id' => '<script>', 'anchor_dx' => 1, 'anchor_dy' => 1],
            ['position_x' => 0, 'position_y' => 0, 'anchor_id' => str_repeat('a', 65), 'anchor_dx' => 1, 'anchor_dy' => 1],
            ['position_x' => 0, 'position_y' => 0, 'anchor_id' => 'ent', 'anchor_dx' => 1e12, 'anchor_dy' => 1],
            ['parent_id' => $parent, 'anchor_id' => 'ent', 'anchor_dx' => 1, 'anchor_dy' => 1],
        ];
        foreach ($invalid as $fields) {
            $this->postJson($url, ['body' => 'Non', ...$fields])->assertUnprocessable();
        }
    }

    public function test_participants_keep_the_absolute_position_up_to_date(): void
    {
        [$owner, $member, $document] = $this->groupDocument();
        $outsider = User::factory()->create();
        Sanctum::actingAs($owner);
        $url = "/api/documents/{$document->id}/comments";
        $id = $this->postJson($url, [
            'body' => 'Suit l’entité', 'position_x' => 10, 'position_y' => 10,
            'anchor_id' => 'ent', 'anchor_dx' => 5, 'anchor_dy' => 5,
        ])->json('data.id');

        Sanctum::actingAs($member);
        $this->patchJson("/api/comments/{$id}/position", ['position_x' => 305, 'position_y' => 205])
            ->assertOk()
            ->assertJsonPath('data.position', ['x' => 305, 'y' => 205])
            ->assertJsonPath('data.anchor.dx', 5);

        Sanctum::actingAs($outsider);
        $this->patchJson("/api/comments/{$id}/position", ['position_x' => 0, 'position_y' => 0])->assertNotFound();

        Sanctum::actingAs($owner);
        $this->patchJson("/api/comments/{$id}/position", ['position_x' => 1e12, 'position_y' => 0])->assertUnprocessable();
        $this->patchJson("/api/comments/{$id}/position", ['position_x' => 1])->assertUnprocessable();
    }

    public function test_only_a_bubble_can_move(): void
    {
        [$owner, , $document] = $this->groupDocument();
        Sanctum::actingAs($owner);
        $url = "/api/documents/{$document->id}/comments";
        $root = $this->postJson($url, ['body' => 'Racine', 'position_x' => 0, 'position_y' => 0])->json('data.id');
        $reply = $this->postJson($url, ['body' => 'Réponse', 'parent_id' => $root])->json('data.id');
        $general = $this->postJson($url, ['body' => 'En général'])->json('data.id');

        foreach ([$reply, $general] as $id) {
            $this->patchJson("/api/comments/{$id}/position", ['position_x' => 1, 'position_y' => 1])
                ->assertUnprocessable()->assertJsonValidationErrors('position_x');
        }
    }
}
