<?php

namespace BeyondCode\QueryDetector\Tests;

use Route;
use Illuminate\Support\Facades\Event;
use BeyondCode\QueryDetector\QueryDetector;
use BeyondCode\QueryDetector\Events\QueryDetected;
use BeyondCode\QueryDetector\Tests\Models\Post;
use BeyondCode\QueryDetector\Tests\Models\Author;
use BeyondCode\QueryDetector\Tests\Models\Comment;

class QueryDetectorTest extends TestCase
{
    public function test_it_detects_n1_query_on_properties()
    {
        Route::get('/', function (){
            $authors = Author::all();

            foreach ($authors as $author) {
                $author->profile;
            }
        });

        $this->get('/');

        $queries = app(QueryDetector::class)->getDetectedQueries();

        $this->assertCount(1, $queries);

        $this->assertSame(Author::count(), $queries[0]['count']);
        $this->assertSame(Author::class, $queries[0]['model']);
        $this->assertSame('profile', $queries[0]['relation']);
    }

    public function test_it_detects_n1_query_on_multiple_requests()
    {
        Route::get('/', function (){
            $authors = Author::get();

            foreach ($authors as $author) {
                $author->profile;
            }
        });

        // first request
        $this->get('/');
        $queries = app(QueryDetector::class)->getDetectedQueries();
        $this->assertCount(1, $queries);
        $this->assertSame(Author::count(), $queries[0]['count']);
        $this->assertSame(Author::class, $queries[0]['model']);
        $this->assertSame('profile', $queries[0]['relation']);

        // second request
        $this->get('/');
        $queries = app(QueryDetector::class)->getDetectedQueries();
        $this->assertCount(1, $queries);
        $this->assertSame(Author::count(), $queries[0]['count']);
        $this->assertSame(Author::class, $queries[0]['model']);
        $this->assertSame('profile', $queries[0]['relation']);
    }

    public function test_it_does_not_detect_a_false_n1_query_on_multiple_requests()
    {
        Route::get('/', function (){
            $authors = Author::with("profile")->get();

            foreach ($authors as $author) {
                $author->profile;
            }
        });

        // first request
        $this->get('/');
        $this->assertCount(0, app(QueryDetector::class)->getDetectedQueries());

        // second request
        $this->get('/');
        $this->assertCount(0, app(QueryDetector::class)->getDetectedQueries());
    }

    public function test_it_ignores_eager_loaded_relationships()
    {
        Route::get('/', function (){
            $authors = Author::with('profile')->get();

            foreach ($authors as $author) {
                $author->profile;
            }
        });

        $this->get('/');

        $queries = app(QueryDetector::class)->getDetectedQueries();

        $this->assertCount(0, $queries);
    }

    public function test_it_detects_n1_queries_from_builder()
    {
        Route::get('/', function (){
            $authors = Author::with('profile')->get();

            foreach ($authors as $author) {
                $author->profile;
                $author->posts()->where(1)->get();
            }
        });

        $this->get('/');

        $queries = app(QueryDetector::class)->getDetectedQueries();

        $this->assertCount(1, $queries);

        $this->assertSame(Author::count(), $queries[0]['count']);
        $this->assertSame(Author::class, $queries[0]['model']);
        $this->assertSame(Post::class, $queries[0]['relation']);
    }

    public function test_it_detects_all_n1_queries()
    {
        Route::get('/', function (){
            $authors = Author::with('profile')->get();

            foreach ($authors as $author) {
                $author->profile;
                $author->posts()->where(1)->get();
            }

            foreach (Post::all() as $post) {
                $post->author;
            }
        });

        $this->get('/');

        $queries = app(QueryDetector::class)->getDetectedQueries();

        $this->assertCount(2, $queries);

        $this->assertSame(Author::count(), $queries[0]['count']);
        $this->assertSame(Author::class, $queries[0]['model']);
        $this->assertSame(Post::class, $queries[0]['relation']);

        $this->assertSame(Post::count(), $queries[1]['count']);
        $this->assertSame(Post::class, $queries[1]['model']);
        $this->assertSame('author', $queries[1]['relation']);
    }

    public function test_it_detects_n1_queries_on_morph_relations()
    {
        Route::get('/', function (){
            foreach (Post::all() as $post) {
                $post->comments;
            }
        });

        $this->get('/');

        $queries = app(QueryDetector::class)->getDetectedQueries();

        $this->assertCount(1, $queries);

        $this->assertSame(Post::count(), $queries[0]['count']);
        $this->assertSame(Post::class, $queries[0]['model']);
        $this->assertSame('comments', $queries[0]['relation']);
    }

    public function test_it_detects_n1_queries_on_morph_relations_with_builder()
    {
        Route::get('/', function (){
            foreach (Post::all() as $post) {
                $post->comments()->get();
            }
        });

        $this->get('/');

        $queries = app(QueryDetector::class)->getDetectedQueries();

        $this->assertCount(1, $queries);

        $this->assertSame(Post::count(), $queries[0]['count']);
        $this->assertSame(Post::class, $queries[0]['model']);
        $this->assertSame(Comment::class, $queries[0]['relation']);
    }

    public function test_it_can_be_disabled()
    {
        $this->app['config']->set('querydetector.enabled', false);

        Route::get('/', function (){
            foreach (Post::all() as $post) {
                $post->comments()->get();
            }
        });

        $this->get('/');

        $queries = app(QueryDetector::class)->getDetectedQueries();

        $this->assertCount(0, $queries);
    }

    public function test_it_ignores_whitelisted_relations()
    {
        $this->app['config']->set('querydetector.enabled', true);
        $this->app['config']->set('querydetector.except', [
            Post::class => [
                Comment::class
            ]
        ]);

        Route::get('/', function (){
            foreach (Post::all() as $post) {
                $post->comments()->get();
            }
        });

        $this->get('/');

        $queries = app(QueryDetector::class)->getDetectedQueries();

        $this->assertCount(0, $queries);
    }

    public function test_it_ignores_whitelisted_relations_with_attributes()
    {
        $this->app['config']->set('querydetector.enabled', true);
        $this->app['config']->set('querydetector.except', [
            Post::class => [
                'comments'
            ]
        ]);

        Route::get('/', function (){
            foreach (Post::all() as $post) {
                $post->comments;
            }
        });

        $this->get('/');

        $queries = app(QueryDetector::class)->getDetectedQueries();

        $this->assertCount(0, $queries);
    }

    public function test_it_ignores_redirects()
    {
        Route::get('/', function (){
            foreach (Post::all() as $post) {
                $post->comments;
            }
            return redirect()->to('/random');
        });

        $this->get('/');

        $queries = app(QueryDetector::class)->getDetectedQueries();

        $this->assertCount(1, $queries);
    }

    public function test_it_fires_an_event_if_detects_n1_query()
    {
        Event::fake();

        Route::get('/', function (){
            $authors = Author::all();

            foreach ($authors as $author) {
                $author->profile;
            }
        });

        $this->get('/');

        Event::assertDispatched(QueryDetected::class);
    }

    public function test_it_does_not_fire_an_event_if_there_is_no_n1_query()
    {
        Event::fake();

        Route::get('/', function (){
            $authors = Author::with('profile')->get();

            foreach ($authors as $author) {
                $author->profile;
            }
        });

        $this->get('/');

        Event::assertNotDispatched(QueryDetected::class);
    }
    public function test_it_uses_the_trace_line_to_detect_queries()
    {
        Route::get('/', function (){
            $authors = Author::all();
            $authors2 = Author::all();

            foreach ($authors as $author) {
                $author->profile->city;
            }

            foreach ($authors2 as $author) {
                $author->profile->city;
            }
        });

        $this->get('/');

        $queries = app(QueryDetector::class)->getDetectedQueries();

        $this->assertCount(2, $queries);

        $this->assertSame(Author::count(), $queries[0]['count']);
        $this->assertSame(Author::class, $queries[0]['model']);
        $this->assertSame('profile', $queries[0]['relation']);
    }

    public function test_it_empty_queries()
    {
        Route::get('/', function (){
            $authors = Author::all();

            foreach ($authors as $author) {
                $author->profile;
            }
        });

        $this->get('/');

        $queryDetector = app(QueryDetector::class);

        $queries = $queryDetector->getDetectedQueries();
        $this->assertCount(1, $queries);

        $queryDetector->emptyQueries();
        $queries = $queryDetector->getDetectedQueries();
        $this->assertCount(0, $queries);
    }

    public function test_backtrace_limit_is_configurable()
    {
        // With a limit of a single frame the detector cannot see the
        // Eloquent builder frame, so nothing is detected.
        $this->app['config']->set('querydetector.backtrace_limit', 1);

        Route::get('/', function () {
            foreach (Author::all() as $author) {
                $author->profile;
            }
        });

        $this->get('/');

        $this->assertCount(0, app(QueryDetector::class)->getDetectedQueries());
    }

    public function test_backtrace_limit_can_be_disabled()
    {
        $this->app['config']->set('querydetector.backtrace_limit', 0);

        Route::get('/', function () {
            foreach (Author::all() as $author) {
                $author->profile;
            }
        });

        $this->get('/');

        $this->assertCount(1, app(QueryDetector::class)->getDetectedQueries());
    }
}
