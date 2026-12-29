<?php

/**
 * @license MIT, https://opensource.org/license/mit
 */


namespace Tests;

use Aimeos\Cms\Merge;
use Aimeos\Cms\Utils;


class MergeTest extends CoreTestAbstract
{
    public function testStructuredNoConflict()
    {
        $base = ['a' => 1, 'b' => 2];
        $current = ['a' => 1, 'b' => 2];
        $incoming = ['a' => 1, 'b' => 2];

        [$result, $diff] = Merge::structured( $base, $current, $incoming );

        $this->assertEquals( ['a' => 1, 'b' => 2], $result );
        $this->assertNull( $diff );
    }


    public function testStructuredCurrentSameAsIncoming()
    {
        $base = ['a' => 1];
        $current = ['a' => 2];
        $incoming = ['a' => 2];

        [$result, $diff] = Merge::structured( $base, $current, $incoming );

        $this->assertEquals( ['a' => 2], $result );
        $this->assertNull( $diff );
    }


    public function testStructuredSingleSideChangeIncoming()
    {
        $base = ['a' => 1, 'b' => 2];
        $current = ['a' => 1, 'b' => 2];
        $incoming = ['a' => 1, 'b' => 3];

        [$result, $diff] = Merge::structured( $base, $current, $incoming );

        $this->assertEquals( ['a' => 1, 'b' => 3], $result );
        $this->assertNull( $diff );
    }


    public function testStructuredSingleSideChangeCurrent()
    {
        $base = ['a' => 1, 'b' => 2];
        $current = ['a' => 1, 'b' => 3];
        $incoming = ['a' => 1, 'b' => 2];

        [$result, $diff] = Merge::structured( $base, $current, $incoming );

        $this->assertEquals( ['a' => 1, 'b' => 3], $result );
        $this->assertNotNull( $diff );
        $this->assertEquals( ['previous' => 2, 'current' => 3], $diff['b'] );
    }


    public function testStructuredBothSidesConflict()
    {
        $base = ['a' => 1];
        $current = ['a' => 2];
        $incoming = ['a' => 3];

        [$result, $diff] = Merge::structured( $base, $current, $incoming );

        $this->assertEquals( ['a' => 3], $result );
        $this->assertNotNull( $diff );
        $this->assertEquals( ['previous' => 1, 'current' => 3, 'overwritten' => 2, 'merged' => null], $diff['a'] );
    }


    public function testStructuredNewKeyInCurrent()
    {
        $base = ['a' => 1];
        $current = ['a' => 1, 'b' => 2];
        $incoming = ['a' => 1];

        [$result, $diff] = Merge::structured( $base, $current, $incoming );

        $this->assertEquals( ['a' => 1, 'b' => 2], $result );
        $this->assertNotNull( $diff );
        $this->assertEquals( ['previous' => null, 'current' => 2], $diff['b'] );
    }


    public function testStructuredNewKeyInIncoming()
    {
        $base = ['a' => 1];
        $current = ['a' => 1];
        $incoming = ['a' => 1, 'b' => 2];

        [$result, $diff] = Merge::structured( $base, $current, $incoming );

        $this->assertEquals( ['a' => 1, 'b' => 2], $result );
        $this->assertNull( $diff );
    }


    public function testStructuredDeepEquality()
    {
        $base = ['a' => ['x' => 1]];
        $current = ['a' => ['x' => 1]];
        $incoming = ['a' => ['x' => 2]];

        [$result, $diff] = Merge::structured( $base, $current, $incoming );

        $this->assertEquals( ['a' => ['x' => 2]], $result );
        $this->assertNull( $diff );
    }


    public function testContentNoConflict()
    {
        $base = [['id' => 'a', 'type' => 'text', 'data' => ['text' => 'hello']]];
        $current = [['id' => 'a', 'type' => 'text', 'data' => ['text' => 'hello']]];
        $incoming = [['id' => 'a', 'type' => 'text', 'data' => ['text' => 'hello']]];

        [$result, $diff] = Merge::content( $base, $current, $incoming );

        $this->assertCount( 1, $result );
        $this->assertNull( $diff );
    }


    public function testContentCurrentSameAsIncoming()
    {
        $base = [['id' => 'a', 'type' => 'text', 'data' => ['text' => 'old']]];
        $current = [['id' => 'a', 'type' => 'text', 'data' => ['text' => 'new']]];
        $incoming = [['id' => 'a', 'type' => 'text', 'data' => ['text' => 'new']]];

        [$result, $diff] = Merge::content( $base, $current, $incoming );

        $this->assertCount( 1, $result );
        $this->assertNull( $diff );
    }


    public function testContentOneSideChange()
    {
        $base = [['id' => 'a', 'type' => 'text', 'data' => ['text' => 'old']]];
        $current = [['id' => 'a', 'type' => 'text', 'data' => ['text' => 'changed']]];
        $incoming = [['id' => 'a', 'type' => 'text', 'data' => ['text' => 'old']]];

        [$result, $diff] = Merge::content( $base, $current, $incoming );

        $this->assertCount( 1, $result );
        $this->assertEquals( 'changed', $result[0]['data']['text'] );
        $this->assertNotNull( $diff );
        $this->assertArrayHasKey( 'a', $diff );
        $this->assertArrayNotHasKey( 'overwritten', $diff['a'] );
    }


    public function testContentBothSidesConflict()
    {
        $base = [['id' => 'a', 'type' => 'text', 'data' => ['text' => 'old']]];
        $current = [['id' => 'a', 'type' => 'text', 'data' => ['text' => 'from-other']]];
        $incoming = [['id' => 'a', 'type' => 'text', 'data' => ['text' => 'from-me']]];

        [$result, $diff] = Merge::content( $base, $current, $incoming );

        $this->assertCount( 1, $result );
        $this->assertEquals( 'from-me', $result[0]['data']['text'] );
        $this->assertNotNull( $diff );
        $this->assertArrayHasKey( 'overwritten', $diff['a'] );
    }


    public function testContentBlockAddedByCurrent()
    {
        $base = [['id' => 'a', 'type' => 'text', 'data' => []]];
        $current = [
            ['id' => 'a', 'type' => 'text', 'data' => []],
            ['id' => 'b', 'type' => 'text', 'data' => ['text' => 'new']],
        ];
        $incoming = [['id' => 'a', 'type' => 'text', 'data' => []]];

        [$result, $diff] = Merge::content( $base, $current, $incoming );

        $this->assertCount( 2, $result );
        $this->assertEquals( 'b', $result[1]['id'] );
        $this->assertNotNull( $diff );
        $this->assertArrayHasKey( 'b', $diff );
        $this->assertNull( $diff['b']['previous'] );
    }


    public function testContentBlockRemovedByIncoming()
    {
        $base = [
            ['id' => 'a', 'type' => 'text', 'data' => []],
            ['id' => 'b', 'type' => 'text', 'data' => []],
        ];
        $current = [
            ['id' => 'a', 'type' => 'text', 'data' => []],
            ['id' => 'b', 'type' => 'text', 'data' => []],
        ];
        $incoming = [['id' => 'a', 'type' => 'text', 'data' => []]];

        [$result, $diff] = Merge::content( $base, $current, $incoming );

        $this->assertCount( 1, $result );
        $this->assertEquals( 'a', $result[0]['id'] );
    }


    public function testContentBlockRemovedByCurrent()
    {
        $a = ['id' => 'a', 'type' => 'text', 'data' => ['text' => 'old']];
        $b = ['id' => 'b', 'type' => 'text', 'data' => ['text' => 'removed']];

        // unchanged blocks stay removed and the removal is reported
        [$result, $diff] = Merge::content( [$a, $b], [$a], [['data' => ['text' => 'new']] + $a, $b] );

        $this->assertEquals( ['a'], array_column( $result, 'id' ) );
        $this->assertEquals( 'new', $result[0]['data']['text'] );
        $this->assertEquals( ['b' => ['previous' => $b, 'current' => null]], $diff );

        // blocks changed in the meantime are kept
        [$result] = Merge::content( [$a, $b], [$a], [$a, ['data' => ['text' => 'changed']] + $b] );

        $this->assertEquals( ['a', 'b'], array_column( $result, 'id' ) );
    }


    public function testContentWithRefid()
    {
        $base = [['refid' => 'r1', 'type' => 'reference']];
        $current = [['refid' => 'r1', 'type' => 'reference']];
        $incoming = [['refid' => 'r1', 'type' => 'reference']];

        [$result, $diff] = Merge::content( $base, $current, $incoming );

        $this->assertCount( 1, $result );
        $this->assertNull( $diff );
    }


    public function testContentIncomingOrderWins()
    {
        $base = [
            ['id' => 'a', 'type' => 'text', 'data' => []],
            ['id' => 'b', 'type' => 'text', 'data' => []],
        ];
        $current = [
            ['id' => 'a', 'type' => 'text', 'data' => []],
            ['id' => 'b', 'type' => 'text', 'data' => []],
        ];
        $incoming = [
            ['id' => 'b', 'type' => 'text', 'data' => []],
            ['id' => 'a', 'type' => 'text', 'data' => []],
        ];

        [$result, $diff] = Merge::content( $base, $current, $incoming );

        $this->assertEquals( 'b', $result[0]['id'] );
        $this->assertEquals( 'a', $result[1]['id'] );
    }


    public function testTryNonOverlapping()
    {
        $base = ['a' => 1, 'b' => 2];
        $current = ['a' => 1, 'b' => 3];
        $incoming = ['a' => 4, 'b' => 2];

        $result = $this->merged( $base, $current, $incoming );

        $this->assertEquals( ['a' => 4, 'b' => 3], $result );
    }


    public function testTryConflict()
    {
        $base = ['a' => 1];
        $current = ['a' => 2];
        $incoming = ['a' => 3];

        $this->assertNull( $this->merged( $base, $current, $incoming ) );
    }


    public function testStructuredNestedScalarList()
    {
        $base = ['meta' => ['focus' => [50, 50]]];
        [$result, $diff] = Merge::structured( $base, ['meta' => ['focus' => [20, 50]]], ['meta' => ['focus' => [50, 80]]] );

        $this->assertEquals( ['meta' => ['focus' => [50, 80]]], $result );
        $this->assertNotEmpty( $diff );
    }


    public function testStructuredScalarList()
    {
        [$result, $diff] = Merge::structured( ['focus' => [50, 50]], ['focus' => [20, 50]], ['focus' => [50, 80]] );

        $this->assertEquals( ['focus' => [50, 80]], $result );
        $this->assertEquals( [20, 50], $diff['focus']['overwritten'] ?? null );
    }


    public function testTryNoChanges()
    {
        $base = ['a' => 1, 'b' => 2];
        $current = ['a' => 1, 'b' => 2];
        $incoming = ['a' => 1, 'b' => 2];

        $this->assertSame( [['x' => $incoming], null], Merge::structured( ['x' => $base], ['x' => $current], ['x' => $incoming] ) );
    }


    public function testStructuredMergedFieldNonOverlapping()
    {
        $base = ['x' => ['a' => 1, 'b' => 2]];
        $current = ['x' => ['a' => 1, 'b' => 3]];
        $incoming = ['x' => ['a' => 4, 'b' => 2]];

        [$result, $diff] = Merge::structured( $base, $current, $incoming );

        $this->assertNotNull( $diff['x']['merged'] );
        $this->assertEquals( ['a' => 4, 'b' => 3], $diff['x']['merged'] );
    }


    public function testStructuredMergedFieldConflict()
    {
        $base = ['x' => ['a' => 1]];
        $current = ['x' => ['a' => 2]];
        $incoming = ['x' => ['a' => 3]];

        [$result, $diff] = Merge::structured( $base, $current, $incoming );

        $this->assertNull( $diff['x']['merged'] );
    }


    public function testStructuredSingleLineIsConflict()
    {
        $base = ['title' => 'A Home 1'];
        $current = ['title' => 'AThe Home 1'];
        $incoming = ['title' => 'A Home 12'];

        [$result, $diff] = Merge::structured( $base, $current, $incoming );

        // one of the editors must decide about texts with a single line
        $this->assertSame( $incoming, $result );
        $this->assertNull( $diff['title']['merged'] );
        $this->assertSame( 'AThe Home 1', $diff['title']['overwritten'] );
    }


    public function testContentMergedFieldNonOverlapping()
    {
        $base = [['id' => 'a', 'type' => 'text', 'data' => ['title' => 'old', 'text' => 'old']]];
        $current = [['id' => 'a', 'type' => 'text', 'data' => ['title' => 'new-title', 'text' => 'old']]];
        $incoming = [['id' => 'a', 'type' => 'text', 'data' => ['title' => 'old', 'text' => 'new-text']]];

        [$result, $diff] = Merge::content( $base, $current, $incoming );

        $this->assertNotNull( $diff['a']['merged'] );
        $this->assertEquals( 'new-title', $diff['a']['merged']['data']['title'] );
        $this->assertEquals( 'new-text', $diff['a']['merged']['data']['text'] );
    }


    public function testContentMergedFieldWithStdClass()
    {
        $base = [json_decode( '{"id":"a","type":"text","data":{"title":"old","text":"old"}}' )];
        $current = [json_decode( '{"id":"a","type":"text","data":{"title":"new-title","text":"old"}}' )];
        $incoming = [['id' => 'a', 'type' => 'text', 'data' => ['title' => 'old', 'text' => 'new-text']]];

        [$result, $diff] = Merge::content( $base, $current, $incoming );

        $this->assertNotNull( $diff['a']['merged'] );
        $this->assertEquals( 'new-title', $diff['a']['merged']['data']['title'] );
        $this->assertEquals( 'new-text', $diff['a']['merged']['data']['text'] );
    }


    public function testStructuredMergedFieldWithStdClass()
    {
        $base = ['x' => json_decode( '{"a":1,"b":2}' )];
        $current = ['x' => json_decode( '{"a":1,"b":3}' )];
        $incoming = ['x' => ['a' => 4, 'b' => 2]];

        [$result, $diff] = Merge::structured( $base, $current, $incoming );

        $this->assertNotNull( $diff['x']['merged'] );
        $this->assertEquals( 4, $diff['x']['merged']['a'] );
        $this->assertEquals( 3, $diff['x']['merged']['b'] );
    }


    public function testTryStringNonOverlapping()
    {
        $base = ['text' => "Hello\n\nWorld"];
        $current = ['text' => "Hi\n\nWorld"];
        $incoming = ['text' => "Hello\n\nEarth"];

        $result = $this->merged( $base, $current, $incoming );

        $this->assertNotNull( $result );
        $this->assertEquals( "Hi\n\nEarth", $result['text'] );
    }


    public function testTryStringConflict()
    {
        $base = ['text' => 'Hello World'];
        $current = ['text' => 'Hi World'];
        $incoming = ['text' => 'Hey World'];

        $result = $this->merged( $base, $current, $incoming );

        $this->assertNull( $result );
    }


    public function testTryWithStdClass()
    {
        $base = ['data' => (object) ['title' => 'old', 'text' => 'old']];
        $current = ['data' => (object) ['title' => 'new-title', 'text' => 'old']];
        $incoming = ['data' => (object) ['title' => 'old', 'text' => 'new-text']];

        $result = $this->merged( $base, $current, $incoming );

        $this->assertNotNull( $result );
        $this->assertEquals( 'new-title', $result['data']['title'] );
        $this->assertEquals( 'new-text', $result['data']['text'] );
    }


    public function testTryStringLineInsertion()
    {
        $base = ['text' => "a\n\nb"];
        $current = ['text' => "a\n\nb\nc"];
        $incoming = ['text' => "new\na\n\nb"];

        $result = $this->merged( $base, $current, $incoming );

        $this->assertNotNull( $result );
        $this->assertEquals( "new\na\n\nb\nc", $result['text'] );
    }


    public function testTryStringLineDeletion()
    {
        $base = ['text' => "one\ntwo\nthree\nfour"];
        $current = ['text' => "one\ntwo\nthree\nfour\nfive"];
        $incoming = ['text' => "one\nthree\nfour"];

        $result = $this->merged( $base, $current, $incoming );

        $this->assertNotNull( $result );
        $this->assertEquals( "one\nthree\nfour\nfive", $result['text'] );
    }


    public function testTryStringKeepsFormat()
    {
        $text = fn( string $title, string $end ) => ['text' => $title . "\n\n  Some *text*\n\n- a\n- b\n" . $end];

        $this->assertSame( $text( '# New', "- c\n" ), $this->merged( $text( '# Old', '' ), $text( '# New', '' ), $text( '# Old', "- c\n" ) ) );
    }


    public function testTryStringKeepsTags()
    {
        $text = fn( string $title, string $end ) => ['text' => Utils::html( "<p title=\"" . $title . "\">Text</p>\n\n<p>" . $end . "</p>" )];

        // tags are always within one line
        $this->assertStringStartsWith( '<p title="one two three">Text</p>' . "\n", $text( "one\ntwo\nthree", 'a' )['text'] );
        $this->assertSame( $text( 'one two', 'b' ), $this->merged( $text( 'one', 'a' ), $text( 'one two', 'a' ), $text( 'one', 'b' ) ) );
        $this->assertNull( $this->merged( $text( 'one two three', 'a' ), $text( '1 two three', 'a' ), $text( 'one two 3', 'a' ) ) );
    }


    #[\PHPUnit\Framework\Attributes\TestWith( ['one two three', 'one two 3', '1 two three'] )]
    #[\PHPUnit\Framework\Attributes\TestWith( ["a\nb\nc", "a\nnew\nb\nc", "a\nB\nc"] )]
    #[\PHPUnit\Framework\Attributes\TestWith( ["a\nb\nc", "A\nb\nc", "a\nB\nc"] )]
    #[\PHPUnit\Framework\Attributes\TestWith( ["a", "a\nb", "a\nc"] )]
    public function testTryStringTouchingChangesAreConflict( string $base, string $current, string $incoming )
    {
        $this->assertNull( $this->merged( ['text' => $base], ['text' => $current], ['text' => $incoming] ) );
    }


    public function testTryStringTooLong()
    {
        $text = fn( string $start, string $end, int $lines ) => ['text' => $start . str_repeat( "\nx", $lines - 2 ) . "\n" . $end];
        $merged = fn( int $lines ) => $this->merged( $text( 'a', 'b', $lines ), $text( 'A', 'b', $lines ), $text( 'a', 'B', $lines ) );

        $this->assertSame( $text( 'A', 'B', 100 ), $merged( 100 ) );
        $this->assertNull( $merged( 1001 ) );
    }


    public function testContentMergedStringFields()
    {
        $base = [['id' => 'a', 'type' => 'text', 'data' => ['text' => "Hello\n\nWorld"]]];
        $current = [['id' => 'a', 'type' => 'text', 'data' => ['text' => "Hi\n\nWorld"]]];
        $incoming = [['id' => 'a', 'type' => 'text', 'data' => ['text' => "Hello\n\nEarth"]]];

        [$result, $diff] = Merge::content( $base, $current, $incoming );

        $this->assertNotNull( $diff['a']['merged'] );
        $this->assertEquals( "Hi\n\nEarth", $diff['a']['merged']['data']['text'] );
    }


    public function testContentMergedStringInsertion()
    {
        $base = [['id' => 'a', 'type' => 'text', 'data' => ['text' => "a\n\nb"]]];
        $current = [['id' => 'a', 'type' => 'text', 'data' => ['text' => "a\n\nb\nc"]]];
        $incoming = [['id' => 'a', 'type' => 'text', 'data' => ['text' => "new\na\n\nb"]]];

        [$result, $diff] = Merge::content( $base, $current, $incoming );

        $this->assertNotNull( $diff['a']['merged'] );
        $this->assertEquals( "new\na\n\nb\nc", $diff['a']['merged']['data']['text'] );
    }


    public function testContentObjectVsArrayKeepsConcurrentField()
    {
        // stored versions decode as objects, the incoming request payload as arrays
        $base = [json_decode( '{"id":"a","type":"image-text","data":{"text":"x","position":"end"}}' )];
        $current = [json_decode( '{"id":"a","type":"image-text","data":{"text":"x","position":"end","ratio":"1-1"}}' )];
        $incoming = [['id' => 'a', 'type' => 'image-text', 'data' => ['text' => 'x', 'position' => 'end']]];

        [$result, $diff] = Merge::content( $base, $current, $incoming );

        // incoming left the block untouched, so the concurrently added field must survive
        // and it must not be reported as an overwrite
        $this->assertCount( 1, $result );
        $this->assertEquals( '1-1', $result[0]['data']['ratio'] );
        $this->assertNotNull( $diff );
        $this->assertArrayNotHasKey( 'overwritten', $diff['a'] );
    }


    public function testContentNonOverlappingFieldsMergedIntoResult()
    {
        $base = [['id' => 'a', 'type' => 'text', 'data' => ['title' => 'old', 'text' => 'old']]];
        $current = [['id' => 'a', 'type' => 'text', 'data' => ['title' => 'new-title', 'text' => 'old']]];
        $incoming = [['id' => 'a', 'type' => 'text', 'data' => ['title' => 'old', 'text' => 'new-text']]];

        [$result, $diff] = Merge::content( $base, $current, $incoming );

        // both non-overlapping edits survive in the stored result, not just in the diff
        $this->assertEquals( 'new-title', $result[0]['data']['title'] );
        $this->assertEquals( 'new-text', $result[0]['data']['text'] );
    }


    public function testStructuredNonOverlappingMergedIntoResult()
    {
        $base = ['x' => ['a' => 1, 'b' => 2]];
        $current = ['x' => ['a' => 1, 'b' => 3]];
        $incoming = ['x' => ['a' => 4, 'b' => 2]];

        [$result, $diff] = Merge::structured( $base, $current, $incoming );

        $this->assertEquals( ['a' => 4, 'b' => 3], $result['x'] );
    }


    public function testStructuredObjectVsArrayKeepsConcurrentField()
    {
        // stored meta/config decode as objects, the incoming request payload as arrays
        $base = ['meta-tags' => json_decode( '{"title":"x"}' )];
        $current = ['meta-tags' => json_decode( '{"title":"x","description":"d"}' )];
        $incoming = ['meta-tags' => ['title' => 'x']];

        [$result, $diff] = Merge::structured( $base, $current, $incoming );

        // incoming left meta-tags untouched, so the concurrently added field must survive
        // and it must not be reported as an overwrite
        $this->assertEquals( 'd', $result['meta-tags']['description'] );
        $this->assertNotNull( $diff );
        $this->assertArrayNotHasKey( 'overwritten', $diff['meta-tags'] );
    }


    #[\PHPUnit\Framework\Attributes\DataProvider( 'listProvider' )]
    public function testContentLists( string $base, string $current, string $incoming, string $expected )
    {
        // files are matched by their ID, other entries by their content
        $file = fn( string $c ) => ['id' => $c, 'type' => 'file'];
        $card = fn( string $c ) => ['title' => $c, 'text' => 'Text ' . $c];

        foreach( [$file, $card] as $entry )
        {
            $block = fn( string $list ) => [['id' => 'a', 'type' => 'x', 'data' => ['list' => array_map( $entry, $list === '' ? [] : str_split( $list ) )]]];
            [$result, $diff] = Merge::content( $block( $base ), $block( $current ), $block( $incoming ) );

            $this->assertSame( $block( $expected )[0]['data']['list'], $result[0]['data']['list'] );
            $this->assertNotNull( $diff );
        }
    }


    public static function listProvider() : array
    {
        return [
            'removed and added' => ['ABC', 'BC', 'ABCD', 'BCD'],
            'added and removed' => ['ABC', 'ABCD', 'BC', 'BCD'],
            'both added' => ['A', 'AB', 'AC', 'ABC'],
            'both added several' => ['A', 'ABC', 'ADE', 'ABCDE'],
            'both added to an empty list' => ['', 'A', 'B', 'AB'],
            'both removed' => ['ABC', 'BC', 'AB', 'B'],
            'added at both ends' => ['AB', 'XAB', 'ABY', 'XABY'],
            'all removed and added' => ['ABC', '', 'ABCD', 'D'],
            'added and all removed' => ['ABC', 'ABCD', '', 'D'],
            'moved by the other and added' => ['ABC', 'CAB', 'ABCD', 'CDAB'],
            'removed by the other and moved' => ['ABCDE', 'ACDE', 'EDCBA', 'EDCA'],
            'both moved' => ['ABC', 'CAB', 'BAC', 'BAC'],
        ];
    }


    public function testListEntriesEdited()
    {
        $item = fn( string $title, string $text = '' ) => ['title' => $title, 'text' => $text];
        $merge = fn( array $current, array $incoming ) => Merge::structured( ['l' => [$item( 'A' ), $item( 'B' ), $item( 'C' )]], ['l' => $current], ['l' => $incoming] );

        // different entries at the same positions
        [$result, $diff] = $merge( [$item( 'X' ), $item( 'B' ), $item( 'C' )], [$item( 'A' ), $item( 'B' ), $item( 'C', 'c' )] );
        $this->assertSame( [$item( 'X' ), $item( 'B' ), $item( 'C', 'c' )], $result['l'] );
        $this->assertSame( $result['l'], $diff['l']['merged'] );
    }


    public function testListEqualEntries()
    {
        $items = fn( string $list ) => array_map( fn( $title ) => ['title' => $title], str_split( $list ) );
        $merge = fn( string $base, string $current, string $incoming ) => Merge::structured( ['l' => $items( $base )], ['l' => $items( $current )], ['l' => $items( $incoming )] );

        $this->assertSame( $items( 'XAAY' ), $merge( 'AA', 'XAA', 'AAY' )[0]['l'] );

        // it's unknown which one was removed
        [$result, $diff] = $merge( 'ABA', 'AB', 'BA' );
        $this->assertSame( $items( 'BA' ), $result['l'] );
        $this->assertNull( $diff['l']['merged'] );
    }


    public function testInvalidBlocksAreIgnored()
    {
        $block = ['id' => 'a', 'type' => 'text', 'data' => ['text' => 'A']];

        $this->assertSame( [$block], Merge::content( ['x', null, $block], [null, $block], [$block] )[0] );
    }


    public function testListEntryEditedByBothIsConflict()
    {
        $entry = fn( string $title ) => ['title' => $title, 'text' => 'same'];
        $incoming = [$entry( 'Y' ), $entry( 'B' ), $entry( 'C' )];

        [$result, $diff] = Merge::structured( ['l' => [$entry( 'A' ), $entry( 'B' )]], ['l' => [$entry( 'X' ), $entry( 'B' )]], ['l' => $incoming] );

        // the edited entry must not be contained twice
        $this->assertSame( $incoming, $result['l'] );
        $this->assertNull( $diff['l']['merged'] );
        $this->assertArrayHasKey( 'overwritten', $diff['l'] );
    }


    public function testListEntriesWithIdEdited()
    {
        $file = fn( string $id, array $focus ) => ['id' => $id, 'focus' => $focus];
        $base = [$file( 'A', [1, 1] ), $file( 'B', [1, 1] )];
        $current = [$file( 'N', [1, 1] ), $file( 'A', [2, 2] ), $file( 'B', [3, 3] )];

        [$result] = Merge::structured( ['l' => $base], ['l' => $current], ['l' => [$file( 'B', [3, 3] ), $file( 'A', [1, 1] )]] );
        $this->assertSame( [$file( 'N', [1, 1] ), $file( 'B', [3, 3] ), $file( 'A', [2, 2] )], $result['l'] );

        // the same field changed by both
        $incoming = [$file( 'B', [4, 4] ), $file( 'A', [1, 1] )];
        [$result, $diff] = Merge::structured( ['l' => $base], ['l' => $current], ['l' => $incoming] );
        $this->assertSame( $incoming, $result['l'] );
        $this->assertNull( $diff['l']['merged'] );
    }


    public function testListEntriesEditedAndRemoved()
    {
        $file = fn( string $id, string $name = '' ) => ['id' => $id, 'name' => $name];
        $merge = fn( array $current, array $incoming ) => Merge::structured( ['l' => [$file( 'A' ), $file( 'B' )]], ['l' => $current], ['l' => $incoming] )[0]['l'];

        // edited entries are kept, no matter which side removed them
        $this->assertSame( [$file( 'A', 'x' ), $file( 'B' )], $merge( [$file( 'B' )], [$file( 'A', 'x' ), $file( 'B' )] ) );
        $this->assertSame( [$file( 'A', 'x' ), $file( 'B' ), $file( 'C' )], $merge( [$file( 'A', 'x' ), $file( 'B' )], [$file( 'B' ), $file( 'C' )] ) );

        // also if the order of the other side is used
        [$result] = Merge::structured(
            ['l' => [$file( 'A' ), $file( 'B' ), $file( 'C' )]],
            ['l' => [$file( 'C' ), $file( 'B' )]],
            ['l' => [$file( 'A', 'x' ), $file( 'B' ), $file( 'C' )]]
        );
        $this->assertSame( [$file( 'A', 'x' ), $file( 'C' ), $file( 'B' )], $result['l'] );
    }


    #[\PHPUnit\Framework\Attributes\TestWith( ['ABC', 'XABC', 'ABC', 'XABC'] )]
    #[\PHPUnit\Framework\Attributes\TestWith( ['ABC', 'XABC', 'ABCY', 'XABCY'] )]
    #[\PHPUnit\Framework\Attributes\TestWith( ['ABC', 'CAB', 'ABC', 'CAB'] )]
    #[\PHPUnit\Framework\Attributes\TestWith( ['ABC', 'CAB', 'ABCY', 'CYAB'] )]
    #[\PHPUnit\Framework\Attributes\TestWith( ['ABC', 'CAB', 'BAC', 'BAC'] )]
    public function testBlockOrder( string $base, string $current, string $incoming, string $expected )
    {
        $blocks = fn( string $ids ) => array_map( fn( $id ) => ['id' => $id, 'type' => 'text', 'data' => ['text' => $id]], str_split( $ids ) );

        [$result] = Merge::content( $blocks( $base ), $blocks( $current ), $blocks( $incoming ) );

        $this->assertSame( $blocks( $expected ), $result );
    }


    public function testBlockOrderIsReported()
    {
        $blocks = fn( string $ids ) => array_map( fn( $id ) => ['id' => $id, 'type' => 'text', 'data' => ['text' => $id]], str_split( $ids ) );

        // moved by the other editor, this one must get the new order
        [, $diff] = Merge::content( $blocks( 'ABC' ), $blocks( 'CAB' ), $blocks( 'ABCY' ) );
        $this->assertEqualsCanonicalizing( ['A', 'B', 'C'], array_keys( $diff ) );
        $this->assertSame( [], array_filter( $diff, fn( $info ) => isset( $info['overwritten'] ) ) );

        // moved by this editor only
        [, $diff] = Merge::content( $blocks( 'ABC' ), $blocks( 'ABC' ), $blocks( 'CAB' ) );
        $this->assertNull( $diff );
    }


    public function testBlockWithoutData()
    {
        $block = ['id' => 'a', 'type' => 'image', 'group' => 'main', 'files' => ['f']];
        $data = ['data' => ['title' => 'A']];

        [$result] = Merge::content( [$block + $data], [$block], [['group' => 'footer'] + $block + $data] );

        $this->assertEquals( [['group' => 'footer'] + $block], $result );
    }


    public function testBlocksAddedWithSameKeyAreConflict()
    {
        $block = fn( string $text ) => ['id' => 'a', 'type' => 'text', 'data' => ['text' => $text]];

        [$result, $diff] = Merge::content( [], [$block( 'A' )], [$block( 'B' )] );

        $this->assertSame( [$block( 'B' )], $result );
        $this->assertSame( ['a' => ['previous' => null, 'current' => $block( 'B' ), 'overwritten' => $block( 'A' ), 'merged' => null]], $diff );
    }


    public function testBlocksWithSameKey()
    {
        $blocks = fn( string ...$texts ) => array_map( fn( $text ) => ['id' => 'a', 'type' => 'text', 'data' => ['text' => $text]], $texts );

        // edited or removed by the other editor
        $this->assertSame( $blocks( '1', '3' ), Merge::content( $blocks( '1', '2' ), $blocks( '1', '3' ), $blocks( '1', '2' ) )[0] );
        $this->assertSame( [], Merge::content( $blocks( '1', '2' ), [], $blocks( '1', '2' ) )[0] );
        $this->assertSame( $blocks( '3' ), Merge::content( $blocks( '1', '2' ), $blocks( '2' ), $blocks( '1', '3' ) )[0] );
    }


    public function testBlockLastFileRemoved()
    {
        $block = fn( string $title, array $file ) => [['id' => 'a', 'type' => 'image', 'data' => ['title' => $title] + $file] + ( $file ? ['files' => ['F']] : [] )];
        $file = ['file' => ['id' => 'F', 'type' => 'file']];

        [$result] = Merge::content( $block( 'A', $file ), $block( 'B', $file ), $block( 'A', [] ) );

        // same as saved without merge
        $this->assertSame( $block( 'B', [] ), $result );
    }


    public function testBlockFilesNotInData()
    {
        $block = fn( string $title, string $text, array $files, string $id ) => [['id' => 'a', 'type' => 'image', 'files' => [$id, ...$files], 'data' => [
            'title' => $title, 'text' => $text, 'file' => ['id' => $id, 'type' => 'file']
        ]]];

        // the first one is replaced, the listed ones are kept, removed and added
        [$result] = Merge::content( $block( 'A', 'a', ['X', 'Y'], '1' ), $block( 'B', 'a', ['X', 'Z'], '2' ), $block( 'A', 'b', ['X', 'Y'], '1' ) );

        $this->assertSame( ['2', 'X', 'Z'], $result[0]['files'] );
    }


    public function testBlocksWithoutUniqueKey()
    {
        $block = fn( array $id, string $text ) => $id + ['type' => 'text', 'data' => ['text' => $text]];
        $incoming = [$block( [], 'A' ), $block( ['id' => 'b'], 'B' ), $block( ['id' => 'b'], 'C' ), $block( [], 'D' )];

        [$result] = Merge::content( [], [], $incoming );

        $this->assertSame( $incoming, $result );
    }


    public function testEditedAndRemovedBlock()
    {
        $block = fn( string $id, string $text ) => ['id' => $id, 'type' => 'text', 'data' => ['text' => $text]];
        $base = [$block( 'a', 'A' ), $block( 'b', 'B' )];

        // removed by this editor but edited by the other one
        [$result, $diff] = Merge::content( $base, [$block( 'a', 'X' ), $block( 'b', 'B' )], [$block( 'b', 'B' )] );
        $this->assertSame( [$block( 'a', 'X' ), $block( 'b', 'B' )], $result );
        $this->assertSame( ['a' => ['previous' => $block( 'a', 'A' ), 'current' => $block( 'a', 'X' )]], $diff );

        // removed by the other editor but edited by this one
        [$result] = Merge::content( $base, [$block( 'b', 'B' )], [$block( 'a', 'X' ), $block( 'b', 'B' )] );
        $this->assertSame( [$block( 'a', 'X' ), $block( 'b', 'B' )], $result );
    }


    public function testFieldRemovedByIncoming()
    {
        $base = ['a' => ['x' => 1], 'b' => 1];

        // unchanged by the other editor
        [$result, $diff] = Merge::structured( $base, ['a' => ['x' => 1], 'b' => 2], ['b' => 1] );
        $this->assertSame( ['b' => 2], $result );
        $this->assertArrayNotHasKey( 'a', $diff );

        // edited by the other editor
        [$result, $diff] = Merge::structured( $base, ['a' => ['x' => 2], 'b' => 1], ['b' => 1] );
        $this->assertEquals( ['a' => ['x' => 2], 'b' => 1], $result );
        $this->assertSame( ['a' => ['previous' => ['x' => 1], 'current' => ['x' => 2]]], $diff );

        // removed by both editors
        [$result] = Merge::structured( $base, ['b' => 2], ['b' => 1] );
        $this->assertSame( ['b' => 2], $result );
    }


    public function testFieldRemovedByOther()
    {
        [$result] = Merge::structured( ['m' => ['a' => 1, 'b' => 1]], ['m' => ['b' => 1]], ['m' => ['a' => 1, 'b' => 2]] );
        $this->assertSame( ['m' => ['b' => 2]], $result );

        [$result, $diff] = Merge::structured( ['a' => ['x' => 1], 'b' => 1], ['b' => 1], ['a' => ['x' => 1], 'b' => 2] );
        $this->assertSame( ['b' => 2], $result );
        $this->assertSame( ['a' => ['previous' => ['x' => 1], 'current' => null]], $diff );
    }


    #[\PHPUnit\Framework\Attributes\TestWith( ['10', '10.0'] )]
    #[\PHPUnit\Framework\Attributes\TestWith( ['01', '1'] )]
    #[\PHPUnit\Framework\Attributes\TestWith( ['1e1', '10'] )]
    public function testNumericTextsAreCompared( string $old, string $new )
    {
        $block = fn( string $price, string $title ) => [['id' => 'a', 'type' => 'x', 'data' => ['price' => $price, 'title' => $title]]];

        [$result, $diff] = Merge::content( $block( $old, 'A' ), $block( $new, 'A' ), $block( $old, 'B' ) );

        $this->assertSame( $block( $new, 'B' ), $result );
        $this->assertNotNull( $diff );
    }


    public function testNumberTypesAreIgnored()
    {
        $block = fn( int|float $num, string $title ) => [['id' => 'a', 'type' => 'x', 'data' => ['num' => $num, 'title' => $title]]];

        // databases may return 1.0 as 1
        [$result, $diff] = Merge::content( $block( 1.0, 'A' ), $block( 1, 'A' ), $block( 1.0, 'B' ) );

        $this->assertSame( $block( 1.0, 'B' ), $result );
        $this->assertNull( $diff );
    }


    public function testListEntriesMixed()
    {
        [$result] = Merge::structured( ['l' => ['x', null]], ['l' => ['x', null, 'y']], ['l' => ['x', null, ['id' => 'A']]] );

        $this->assertSame( ['x', null, 'y', ['id' => 'A']], $result['l'] );
    }


    public function testListEntriesWithGeneratedIds()
    {
        $item = fn( string $title, string $id = '' ) => ['title' => $title] + ( $id ? ['id' => $id] : [] );
        $incoming = [$item( 'A', 'a2' ), $item( 'B', 'b2' )];

        // items stored without ID get different ones from both editors
        [$result, $diff] = Merge::structured(
            ['l' => [$item( 'A' ), $item( 'B' )]],
            ['l' => [$item( 'A', 'a1' ), $item( 'B', 'b1' ), $item( 'C', 'c1' )]],
            ['l' => $incoming]
        );

        $this->assertSame( $incoming, $result['l'] );
        $this->assertNull( $diff['l']['merged'] );
        $this->assertArrayHasKey( 'overwritten', $diff['l'] );
    }


    public function testListEntriesConflicts()
    {
        $conflict = function( array $base, array $current, array $incoming ) {
            [$result, $diff] = Merge::structured( ['l' => $base], ['l' => $current], ['l' => $incoming] );

            $this->assertSame( $incoming, $result['l'] );
            $this->assertNull( $diff['l']['merged'] );
            $this->assertSame( $current, $diff['l']['overwritten'] );
        };

        // entry replaced by the other one while this one edited it
        $a = ['title' => 'A', 'text' => ''];
        $conflict( [$a, ['title' => 'B', 'text' => '']], [$a, ['title' => 'C', 'text' => '']], [$a, ['title' => 'B', 'text' => 'b']] );

        // same entry edited by both, also in different fields
        $conflict( [$a], [['title' => 'X'] + $a], [['text' => 'a'] + $a] );

        // replaced by the other one but edited by this one
        $conflict( [['type' => 'card'] + $a], [['type' => 'card', 'title' => 'X', 'text' => 'x']], [['type' => 'card', 'link' => '/a'] + $a] );

        // edited by one while the other one added, moved or removed entries
        $b = ['title' => 'B', 'text' => 'b'];
        $conflict( [$a, $b], [['title' => 'X'] + $a, $b], [$a, $b, ['title' => 'C']] );
        $conflict( [$a, $b], [['title' => 'X'] + $a, $b], [$b, $a] );
        $conflict( [$a, $b], [['title' => 'X'] + $a, $b], [$b] );

        // replaced by an entry the other one has too
        $conflict( [$a], [$a, $b], [$b] );
        $conflict( [$a, $b], [['title' => 'X'], $b], [$a, ['title' => 'X']] );
        $conflict( [$a, $b], [['title' => 'X'], $b], [['title' => 'X'], ['title' => 'Y']] );

        // IDs generated by the other one
        $conflict( [$a, $b], [['id' => 'a'] + $a, ['id' => 'b'] + $b], [$b] );

        // same ID used twice
        $conflict( [['id' => 'F', 'n' => 1], ['id' => 'F', 'n' => 2]], [['id' => 'F', 'n' => 2]], [['id' => 'F', 'n' => 3], ['id' => 'F', 'n' => 2]] );

        // equal entries
        $conflict( [$a, $a], [['title' => 'X'] + $a, $a], [$a, ['title' => 'Y'] + $a] );
    }


    public function testListEntriesIgnoreNumberTypes()
    {
        $item = fn( string $title, int|float $num ) => ['title' => $title, 'num' => $num];

        [$result] = Merge::structured( ['l' => [$item( 'A', 1 ), $item( 'B', 1 )]], ['l' => [$item( 'B', 1 )]], ['l' => [$item( 'A', 1.0 ), $item( 'B', 1.0 ), $item( 'C', 1.0 )]] );

        $this->assertSame( ['B', 'C'], array_column( $result['l'], 'title' ) );
    }


    public function testListEntriesWithIdReplaced()
    {
        $file = fn( string $id ) => ['id' => $id, 'type' => 'file'];

        // the lists have the same length but contain other files
        [$result] = Merge::structured( ['l' => [$file( 'A' ), $file( 'B' )]], ['l' => [$file( 'X' ), $file( 'B' )]], ['l' => [$file( 'Y' ), $file( 'B' )]] );

        $this->assertSame( [$file( 'X' ), $file( 'Y' ), $file( 'B' )], $result['l'] );
    }


    public function testListEntriesIgnoreFieldOrder()
    {
        // databases may return the fields in another order
        $current = [json_decode( '{"text":"b","title":"B"}' )];
        $incoming = [['title' => 'A', 'text' => 'a'], ['title' => 'B', 'text' => 'b'], ['title' => 'C', 'text' => 'c']];

        [$result] = Merge::structured( ['l' => array_slice( $incoming, 0, 2 )], ['l' => $current], ['l' => $incoming] );

        $this->assertSame( ['B', 'C'], array_column( $result['l'], 'title' ) );
    }


    public function testListAddedByBoth()
    {
        [$result] = Merge::structured( [], ['l' => [['id' => 'A']]], ['l' => [['id' => 'B']]] );

        $this->assertSame( [['id' => 'A'], ['id' => 'B']], $result['l'] );
    }


    public function testTableIsSingleValue()
    {
        $base = [['a', 'b'], ['c', 'd']];

        // changed by one editor
        $this->assertSame( ['t' => [['b', 'a'], ['d', 'c']], 'n' => 2], Merge::structured( ['t' => $base, 'n' => 1], ['t' => [['b', 'a'], ['d', 'c']], 'n' => 1], ['t' => $base, 'n' => 2] )[0] );

        // changed by both, the columns could have been moved
        $incoming = [...$base, ['e', 'f']];
        [$result, $diff] = Merge::structured( ['t' => $base], ['t' => [['b', 'a'], ['d', 'c']]], ['t' => $incoming] );
        $this->assertSame( $incoming, $result['t'] );
        $this->assertNull( $diff['t']['merged'] );
    }


    /**
     * @param array<string, mixed> $base
     * @param array<string, mixed> $current
     * @param array<string, mixed> $incoming
     * @param array<string, mixed> $expected
     */
    #[\PHPUnit\Framework\Attributes\DataProvider('conflictingFields')]
    public function testFieldsChangedByBothKeepOthers( array $base, array $current, array $incoming, array $expected )
    {
        $entry = fn( array $data ) => ['id' => 'a', 'type' => 'text', 'data' => $data];

        [$result, $diff] = Merge::content( [$entry( $base )], [$entry( $current )], [$entry( $incoming )] );

        $this->assertEquals( [$entry( $expected )], $result );
        $this->assertEquals( $result[0], $diff['a']['merged'] );
        $this->assertEquals( $entry( $current ), $diff['a']['overwritten'] );

        // the same for the entries of meta and config
        [$result] = Merge::structured( ['x' => $entry( $base )], ['x' => $entry( $current )], ['x' => $entry( $incoming )] );

        $this->assertEquals( ['x' => $entry( $expected )], $result );
    }


    /**
     * @return array<string, array<int, array<string, mixed>>>
     */
    public static function conflictingFields() : array
    {
        return [
            'scalar' => [['n' => 1, 't' => 'a'], ['n' => 2, 't' => 'b'], ['n' => 3, 't' => 'a'], ['n' => 3, 't' => 'b']],
            'scalar added by both' => [['t' => 'a'], ['n' => 2, 't' => 'b'], ['n' => 3, 't' => 'a'], ['n' => 3, 't' => 'b']],
            'object added by both' => [['t' => 'a'], ['o' => ['x' => 1]], ['t' => 'a', 'o' => ['y' => 2]], ['o' => ['x' => 1, 'y' => 2]]],
            'object with other field' => [
                ['n' => 1, 'o' => []], ['n' => 2, 'o' => ['x' => 1]], ['n' => 3, 'o' => ['y' => 2]], ['n' => 3, 'o' => ['x' => 1, 'y' => 2]]
            ],
            // values of the same object belong together, e.g. the image and the position of a map
            'conflict in object' => [
                ['m' => ['i' => 'a', 'z' => 1]], ['m' => ['i' => 'b', 'z' => 2], 't' => 'b'], ['m' => ['i' => 'c', 'z' => 1]],
                ['m' => ['i' => 'c', 'z' => 1], 't' => 'b']
            ],
        ];
    }


    public function testFieldsChangedByBothFiles()
    {
        $entry = fn( string $file, array $files, array $data = [] ) => [
            'id' => 'a', 'type' => 'image', 'data' => ['file' => ['id' => $file, 'type' => 'file']] + $data, 'files' => $files
        ];

        // files of replaced values don't stay in the list
        [$result] = Merge::content( [$entry( '1', ['1'] )], [$entry( '2', ['2'], ['t' => 'b'] )], [$entry( '3', ['3'] )] );
        $this->assertEquals( [$entry( '3', ['3'], ['t' => 'b'] )], $result );

        // files which are only part of the list are kept unless one side removed them
        [$result] = Merge::content( [$entry( '1', ['1', '9'] )], [$entry( '2', ['2', '9'], ['t' => 'b'] )], [$entry( '3', ['3', '9'] )] );
        $this->assertEquals( [$entry( '3', ['3', '9'], ['t' => 'b'] )], $result );

        [$result] = Merge::content( [$entry( '1', ['1', '9'] )], [$entry( '2', ['2'], ['t' => 'b'] )], [$entry( '3', ['3', '9'] )] );
        $this->assertEquals( [$entry( '3', ['3'], ['t' => 'b'] )], $result );
    }


    public function testFieldsChangedByBothOtherType()
    {
        $entry = fn( string $type, array $data ) => ['id' => 'a', 'type' => $type, 'data' => $data];
        $current = $entry( 'html', ['n' => 2, 't' => 'b'] );
        $incoming = $entry( 'text', ['n' => 3] );

        [$result, $diff] = Merge::content( [$entry( 'text', ['n' => 1] )], [$current], [$incoming] );

        $this->assertEquals( [$incoming], $result );
        $this->assertNull( $diff['a']['merged'] );

        // also if it's no entry any more
        [$result] = Merge::structured( ['x' => $entry( 'text', ['n' => 1] )], ['x' => $current], ['x' => 'text'] );

        $this->assertEquals( ['x' => 'text'], $result );
    }


    /**
     * Returns the merged value of a field changed by both sides or NULL on conflict.
     */
    private function merged( array $base, array $current, array $incoming ) : ?array
    {
        return Merge::structured( ['x' => $base], ['x' => $current], ['x' => $incoming] )[1]['x']['merged'];
    }
}
