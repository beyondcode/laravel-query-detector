<?php

namespace BeyondCode\QueryDetector\Tests;

use BeyondCode\QueryDetector\Outputs\Alert;
use Illuminate\Http\Response as IlluminateResponse;
use Illuminate\Support\Collection;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\Response;

class AlertTest extends TestCase
{
    public function testPreservesOriginalView()
    {
        $original = \Mockery::mock(View::class);
        $original->shouldReceive('render')->once()->andReturn('<html><body>Page</body></html>');

        $response = new IlluminateResponse($original);
        $response->headers->set('Content-Type', 'text/html');

        (new Alert)->output($this->detectedQueries(), $response);

        $this->assertSame($original, $response->original);
        $this->assertStringContainsString('Found the following N+1 queries', $response->getContent());
    }

    public function testAddsAlertToSymfonyResponse()
    {
        $response = new Response('<html><body>Page</body></html>');
        $response->headers->set('Content-Type', 'text/html');

        (new Alert)->output($this->detectedQueries(), $response);

        $this->assertFalse(property_exists($response, 'original'));
        $this->assertStringContainsString('Found the following N+1 queries', $response->getContent());
    }

    private function detectedQueries()
    {
        return new Collection([
            ['model' => 'App\\Models\\Post', 'relation' => 'comments'],
        ]);
    }
}
