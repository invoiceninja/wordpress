<?php

namespace InvoiceNinja\Tests\V2;

use Brain\Monkey\Functions;
use InvoiceNinja\Forms\FormConfig;
use InvoiceNinja\Forms\ProductList;
use InvoiceNinja\Forms\QuoteCreator;
use InvoiceNinja\Forms\QuotePayload;
use InvoiceNinja\Forms\TagManager;
use InvoiceNinja\Tests\TestCase;

class FormsTest extends TestCase
{
    protected function set_up(): void
    {
        parent::set_up();
        Functions\when( 'sanitize_textarea_field' )->alias( 'trim' );
        Functions\when( 'wp_strip_all_tags' )->alias( 'strip_tags' );
    }

    public function testEmailIsAlwaysShownAndRequired()
    {
        $config = FormConfig::fromAttributes( [ 'showPhone' => false, 'requireLastName' => 'true', 'requireMessage' => false ], [ 'P1' ] );
        $this->assertTrue( $config['fields']['email']['show'] );
        $this->assertTrue( $config['fields']['email']['required'] );
        $this->assertFalse( $config['fields']['phone']['show'] );
        $this->assertFalse( $config['fields']['phone']['required'] );
        $this->assertTrue( $config['fields']['last_name']['required'] );
        $this->assertFalse( $config['fields']['message']['required'] );
        $this->assertSame( [ 'P1' ], $config['products'] );
    }

    public function testBlockProductsWinOverDefaultsAndNoProductsHidesTheField()
    {
        $this->assertSame( [ 'P2', 'P3' ], FormConfig::fromAttributes( [ 'products' => 'P2, P3,P2,bad id' ], [ 'P1' ] )['products'] );
        $none = FormConfig::fromAttributes( [ 'requireProduct' => true ], [] );
        $this->assertFalse( $none['fields']['product']['show'] );
        $this->assertFalse( $none['fields']['product']['required'] );
    }

    public function testARequestedProductIsAddedToTheForm()
    {
        $listed = FormConfig::fromAttributes( [ 'products' => [ 'P1', 'P2' ] ] );
        $this->assertSame( $listed, FormConfig::withProduct( $listed, 'P2' ), 'already offered' );
        $this->assertSame( [ 'P9', 'P1', 'P2' ], FormConfig::withProduct( $listed, 'P9' )['products'] );
        // A form without the product question asks only about this one.
        $hidden = FormConfig::withProduct( FormConfig::fromAttributes( [ 'products' => [ 'P1' ], 'showProduct' => false ] ), 'P9' );
        $this->assertTrue( $hidden['fields']['product']['show'] );
        $this->assertSame( [ 'P9' ], $hidden['products'] );
    }

    /** Four products as ticked: Zebra (Tools), apple (Gifts and Tools), Édam (none), Boots (Wear). */
    private function productRows(): array
    {
        $tools = [ 'id' => 'T1', 'slug' => 'hand-tools', 'name' => 'Tools' ];
        $gifts = [ 'id' => 'T2', 'slug' => 'gifts', 'name' => 'Gifts' ];
        $wear  = [ 'id' => '', 'slug' => 'wear', 'name' => 'Wear' ];
        $row   = fn( $id, $title, $price, $date, $categories ) => compact( 'id', 'title', 'price', 'date', 'categories' );
        return [
            $row( 'P1', 'Zebra', 5.0, '2026-01-03 00:00:00', [ $tools ] ),
            $row( 'P2', 'apple', 9.0, '2026-01-01 00:00:00', [ $tools, $gifts ] ),
            $row( '33', 'Édam', 5.0, '2026-01-04 00:00:00', [] ),
            $row( 'P4', 'Boots', 1.0, '2026-01-02 00:00:00', [ $wear ] ),
        ];
    }

    public function testProductsFollowTheTickedNameOrShopOrder()
    {
        Functions\when( 'remove_accents' )->alias( fn( $s ) => str_replace( 'É', 'E', $s ) );
        $ids = fn( $sort, $shop = [] ) => ProductList::arrange( $this->productRows(), $sort, false, $shop )[0]['ids'];
        $this->assertSame( [ 'P1', 'P2', '33', 'P4' ], $ids( 'ticked', [ 'orderBy' => 'price' ] ) );
        $this->assertSame( [ 'P2', 'P4', '33', 'P1' ], $ids( 'title', [ 'orderBy' => 'price' ] ) );
        $this->assertSame( [ 'P2', 'P4', '33', 'P1' ], $ids( 'shop' ), 'no Products block on the shop page: by name, its default' );
        $this->assertSame( [ 'P4', '33', 'P1', 'P2' ], $ids( 'shop', [ 'orderBy' => 'price' ] ), 'a tie goes by name' );
        $this->assertSame( [ '33', 'P1', 'P4', 'P2' ], $ids( 'shop', [ 'orderBy' => 'date' ] ) );
        $this->assertSame( [ '33', 'P1', 'P2', 'P4' ], $ids( 'shop', [ 'orderBy' => 'custom', 'productOrder' => [ 'GONE', '33', 'P1' ] ] ), 'the rest by name' );
    }

    public function testProductsAreGroupedOnceEachInTheShopsCategoryOrder()
    {
        Functions\when( 'remove_accents' )->returnArg();
        Functions\when( 'sanitize_title' )->alias( 'strtolower' );
        $groups = fn( $shop ) => array_map( fn( $g ) => $g['name'] . ':' . implode( ',', $g['ids'] ), ProductList::arrange( $this->productRows(), 'title', true, $shop ) );
        $this->assertSame( [ 'Gifts:P2', 'Tools:P1', 'Wear:P4', ':33' ], $groups( [] ), 'by name, products without a category last' );
        $this->assertSame( [ 'Wear:P4', 'Tools:P2,P1', ':33' ], $groups( [ 'categories' => [ 'Wear', 'T1' ] ] ), 'the chosen ones first, by slug or tag id' );
        $this->assertSame( [ [ 'name' => '', 'ids' => [] ] ], ProductList::arrange( [], 'ticked', true ) );
    }

    public function testConsentNeedsAPageToBeRequired()
    {
        $config = FormConfig::fromAttributes( [ 'privacyPage' => '12', 'termsPage' => 0, 'requireTerms' => true ] );
        $this->assertSame( [ 'page' => 12, 'required' => true ], $config['privacy'] );
        $this->assertSame( [ 'page' => 0, 'required' => false ], $config['terms'] );
    }

    public function testSignedTokensRejectTamperingAndOtherSecrets()
    {
        $config = FormConfig::fromAttributes( [ 'products' => [ 'P1' ] ] );
        $token  = FormConfig::sign( $config, 1700000000, 'secret-one' );
        $this->assertSame( [ 'config' => $config, 'time' => 1700000000 ], FormConfig::verify( $token, 'secret-one' ) );
        $this->assertNull( FormConfig::verify( $token, 'secret-two' ) );
        [ $data, $mac ] = explode( '.', $token );
        $forged = rtrim( strtr( base64_encode( json_encode( [ FormConfig::fromAttributes( [ 'products' => [ 'P1', 'P9' ] ] ), 1700000000 ] ) ), '+/', '-_' ), '=' );
        $this->assertNull( FormConfig::verify( $forged . '.' . $mac, 'secret-one' ) );
        $this->assertNull( FormConfig::verify( 'garbage', 'secret-one' ) );
    }

    public function testValidationReportsEachFieldAndChecksProductsAgainstTheConfig()
    {
        $config = FormConfig::fromAttributes( [ 'products' => [ 'P1' ], 'privacyPage' => 5, 'requirePhone' => true ] );
        $result = FormConfig::validate( $config, [ 'email' => 'nope', 'first_name' => '', 'phone' => 'call me', 'product' => 'P2', 'message' => 'Hi' ] );
        $this->assertSame( [ 'first_name', 'email', 'phone', 'product', 'privacy' ], array_keys( $result['errors'] ) );

        $ok = FormConfig::validate( $config, [ 'email' => ' Jane@Example.com ', 'first_name' => 'Jane', 'phone' => '+1 (555) 010-0', 'product' => FormConfig::NOT_SURE, 'message' => 'Hi', 'privacy' => 'true', 'terms' => true ] );
        $this->assertSame( [], $ok['errors'] );
        $this->assertSame( 'jane@example.com', $ok['values']['email'] );
        $this->assertSame( [ 'privacy' => true ], $ok['consents'], 'no terms page, so no terms consent' );
    }

    public function testOneProductUnlessTheFormTakesSeveral()
    {
        $base   = [ 'email' => 'a@b.co', 'first_name' => 'A', 'message' => 'Hi' ];
        $single = FormConfig::fromAttributes( [ 'products' => [ 'P1', 'P2' ] ] );
        $this->assertFalse( $single['multiple'] );
        $this->assertSame( 'P1', FormConfig::validate( $single, $base + [ 'product' => 'P1' ] )['values']['product'] );
        $this->assertArrayHasKey( 'product', FormConfig::validate( $single, $base + [ 'product' => [ 'P1', 'P2' ] ] )['errors'], 'one answer only' );

        $multi = FormConfig::fromAttributes( [ 'products' => [ 'P1', 'P2' ], 'productMultiple' => true, 'requireProduct' => true ] );
        $this->assertTrue( $multi['multiple'] );
        $ok = FormConfig::validate( $multi, $base + [ 'product' => [ 'P2', 'P1', 'P2', '' ] ] );
        $this->assertSame( [], $ok['errors'] );
        $this->assertSame( 'P2,P1', $ok['values']['product'], 'in the order chosen, without repeats' );
        $this->assertSame( [ 'P2', 'P1' ], FormConfig::chosen( $ok['values']['product'] ) );
        $this->assertSame( 'P1', FormConfig::validate( $multi, $base + [ 'product' => 'P1' ] )['values']['product'], 'a single value still counts' );
        $this->assertArrayHasKey( 'product', FormConfig::validate( $multi, $base + [ 'product' => [ 'P1', 'P9' ] ] )['errors'], 'only the listed products' );
        $this->assertArrayHasKey( 'product', FormConfig::validate( $multi, $base + [ 'product' => [] ] )['errors'], 'required' );
    }

    public function testEachChosenProductBecomesALineAndNotSureGoesInTheNotes()
    {
        $body = QuotePayload::quoteBody( 'C1', '', 'Ref: x', [ [ 'product_key' => 'A', 'price' => 1.0 ], [ 'product_key' => '', 'price' => 2.0 ], [ 'product_key' => 'B', 'price' => 3.0 ] ], [] );
        $this->assertSame( [ 'A', 'B' ], array_column( $body['line_items'], 'product_key' ) );
        $notes = QuotePayload::privateNotes( 'm', [ 'product' => 'P1,' . FormConfig::NOT_SURE ], [], 'shop.example.com' );
        $this->assertStringContainsString( 'Product: Not sure yet', $notes );
    }

    public function testHiddenFieldsAreIgnoredAndLongValuesRefused()
    {
        $config = FormConfig::fromAttributes( [ 'showPhone' => false ] );
        $result = FormConfig::validate( $config, [ 'email' => 'a@b.co', 'first_name' => str_repeat( 'x', 101 ), 'phone' => '123', 'message' => 'Hi' ] );
        $this->assertSame( '', $result['values']['phone'] );
        $this->assertArrayHasKey( 'first_name', $result['errors'] );
    }

    public function testRedirectMustBeAFullWebAddress()
    {
        $this->assertSame( 'https://shop.example.com/thanks/', FormConfig::redirectUrl( ' https://shop.example.com/thanks/ ' ) );
        $this->assertSame( 'http://wp.localhost:8089/thanks', FormConfig::redirectUrl( 'http://wp.localhost:8089/thanks' ) );
        $this->assertSame( '', FormConfig::redirectUrl( 'javascript:alert(1)' ) );
        $this->assertSame( '', FormConfig::redirectUrl( '/thanks' ) );
        $this->assertSame( '', FormConfig::redirectUrl( '' ) );
    }

    public function testTagNamesLoseCommasAndRepeats()
    {
        $this->assertSame( 'Web site', QuotePayload::tagName( ' Web,site ' ) );
        $this->assertSame( 191, mb_strlen( QuotePayload::tagName( str_repeat( 'é', 300 ) ) ) );
        $this->assertSame( [ 'Quote request', 'web' ], QuotePayload::tagNames( 'Quote request, web, Web,, ' ), 'the first spelling wins' );
        $this->assertSame( [ 'A B' ], QuotePayload::tagNames( [ 'A,B', 'a b' ] ) );
    }

    public function testQuoteBodyHasTheLineItemAndTagsOnlyWhenThereAreSome()
    {
        $body = QuotePayload::quoteBody( 'C1', 'Message', 'Ref: x', [ [ 'product_key' => 'Widget', 'notes' => 'n', 'price' => 10.5 ] ], [ 'T1', 'T1', 'T2' ] );
        $this->assertSame( 'C1', $body['client_id'] );
        $this->assertSame( 'Message', $body['public_notes'] );
        $this->assertSame( [ [ 'product_key' => 'Widget', 'notes' => 'n', 'cost' => 10.5, 'quantity' => 1 ] ], $body['line_items'] );
        $this->assertSame( [ 'T1', 'T2' ], $body['tags'] );

        $bare = QuotePayload::quoteBody( 'C1', '', 'Ref: x', [], [] );
        $this->assertSame( [], $bare['line_items'] );
        $this->assertArrayNotHasKey( 'tags', $bare, 'sending tags replaces the list, so none are sent when there are none' );
    }

    public function testExistingQuoteIsFoundByItsWholeMarkerOnly()
    {
        $marker = QuotePayload::marker( 'K7', 1, 'abcd' );
        $this->assertSame( 'wp_k7_lead_1_abcd', $marker );
        $quotes = [
            [ 'id' => 'Q12', 'client_id' => 'C1', 'private_notes' => "Form\nRef: wp_k7_lead_1_abcdef" ],
            [ 'id' => 'QX', 'client_id' => 'C2', 'private_notes' => "Ref: $marker" ],
            [ 'id' => 'QD', 'client_id' => 'C1', 'private_notes' => "Ref: $marker", 'is_deleted' => true ],
            [ 'id' => 'Q1', 'client_id' => 'C1', 'private_notes' => "Quote Request Form\nRef: $marker" ],
        ];
        $this->assertSame( 'Q1', QuotePayload::findByMarker( $quotes, $marker, 'C1' )['id'] );
        $this->assertNull( QuotePayload::findByMarker( $quotes, $marker, 'C3' ) );
    }

    public function testPrivateNotesCarryPhoneConsentAndMarker()
    {
        $notes = QuotePayload::privateNotes( 'wp_k7_lead_3_ff', [ 'phone' => '555', 'product' => FormConfig::NOT_SURE ], [ 'privacy' => [ 'agreed' => true, 'at' => 0, 'title' => 'Privacy Policy' ], 'terms' => [ 'agreed' => false, 'title' => 'Terms' ] ], 'shop.example.com' );
        $this->assertStringContainsString( 'shop.example.com', $notes );
        $this->assertStringContainsString( 'Phone: 555', $notes );
        $this->assertStringContainsString( 'Not sure yet', $notes );
        $this->assertStringContainsString( 'Agreed to Privacy Policy at 1970-01-01 00:00 UTC', $notes );
        $this->assertStringNotContainsString( 'Terms', $notes );
        $this->assertStringEndsWith( "\nRef: wp_k7_lead_3_ff", $notes );
    }

    public function testQuantityAndNeededByAreOffUntilTheBlockTurnsThemOn()
    {
        $off = FormConfig::fromAttributes( [], [ 'P1' ] );
        $this->assertFalse( $off['fields']['quantity']['show'] );
        $this->assertFalse( $off['fields']['needed_by']['show'] );
        $this->assertSame( '', FormConfig::validate( $off, [ 'email' => 'a@b.co', 'first_name' => 'A', 'message' => 'Hi', 'quantity' => 'lots' ] )['values']['quantity'] );

        $on = FormConfig::fromAttributes( [ 'showQuantity' => true, 'showNeededBy' => 'true', 'requireNeededBy' => true ], [ 'P1' ] );
        $this->assertTrue( $on['fields']['quantity']['show'] );
        $this->assertFalse( $on['fields']['quantity']['required'] );
        $this->assertTrue( $on['fields']['needed_by']['required'] );
    }

    public function testQuantityIsAWholeNumberAndNeededByARealFutureDate()
    {
        Functions\when( 'number_format_i18n' )->alias( 'number_format' );
        $this->assertSame( 24, FormConfig::quantity( '24' ) );
        $this->assertSame( 1200, FormConfig::quantity( '1,200' ) );
        $this->assertSame( 1200, FormConfig::quantity( ' 1 200 ' ) );
        $this->assertNull( FormConfig::quantity( '1.5' ) );
        $this->assertNull( FormConfig::quantity( '0' ) );
        $this->assertNull( FormConfig::quantity( 'about 20' ) );
        $this->assertNull( FormConfig::quantity( '99999999' ) );

        $now = gmmktime( 12, 0, 0, 11, 17, 2026 );
        $this->assertTrue( FormConfig::neededBy( '2026-12-01', $now ) );
        $this->assertTrue( FormConfig::neededBy( '2026-11-16', $now ), 'yesterday in UTC can still be today somewhere' );
        $this->assertFalse( FormConfig::neededBy( '2026-11-10', $now ) );
        $this->assertFalse( FormConfig::neededBy( '2026-02-30', $now ) );
        $this->assertFalse( FormConfig::neededBy( '12/01/2026', $now ) );
        $this->assertFalse( FormConfig::neededBy( '2040-01-01', $now ) );

        $config = FormConfig::fromAttributes( [ 'showQuantity' => true, 'showNeededBy' => true ], [ 'P1' ] );
        $base   = [ 'email' => 'a@b.co', 'first_name' => 'A', 'message' => 'Hi' ];
        $bad    = FormConfig::validate( $config, $base + [ 'quantity' => 'a dozen', 'needed_by' => '2020-01-01' ], $now );
        $this->assertSame( [ 'quantity', 'needed_by' ], array_keys( $bad['errors'] ) );
        $ok = FormConfig::validate( $config, $base + [ 'quantity' => '1,200', 'needed_by' => '2026-12-01' ], $now );
        $this->assertSame( [], $ok['errors'] );
        $this->assertSame( '1200', $ok['values']['quantity'] );
        $this->assertSame( '2026-12-01', $ok['values']['needed_by'] );
    }

    public function testTheQuantityGoesOnTheLineAndTheDateInThePrivateNotes()
    {
        $body = QuotePayload::quoteBody( 'C1', '', 'Ref: x', [ [ 'product_key' => 'Widget', 'price' => 10.0, 'quantity' => 24 ] ], [] );
        $this->assertSame( 24, $body['line_items'][0]['quantity'] );
        $this->assertArrayNotHasKey( 'due_date', $body, "a quote's due date is when it expires" );

        $fields = [ 'quantity' => '24', 'needed_by' => '2026-12-01' ];
        $on     = QuotePayload::privateNotes( 'm', $fields, [], 'shop.example.com', true );
        $this->assertStringContainsString( 'Needed by: 2026-12-01', $on );
        $this->assertStringNotContainsString( 'Quantity', $on, 'already the line quantity' );
        $off = QuotePayload::privateNotes( 'm', $fields + [ 'product' => FormConfig::NOT_SURE ], [], 'shop.example.com' );
        $this->assertStringContainsString( 'Quantity requested: 24', $off, 'no line to put it on' );
        $this->assertStringEndsWith( "\nRef: m", $off );
    }

    public function testProductChoicesAreChipsUpToSixUnlessTheBlockSays()
    {
        $this->assertTrue( \InvoiceNinja\Forms\QuoteForm::useChips( 'auto', 6 ) );
        $this->assertFalse( \InvoiceNinja\Forms\QuoteForm::useChips( 'auto', 7 ) );
        $this->assertFalse( \InvoiceNinja\Forms\QuoteForm::useChips( 'dropdown', 2 ) );
        $this->assertTrue( \InvoiceNinja\Forms\QuoteForm::useChips( 'chips', 20 ) );
        $this->assertTrue( \InvoiceNinja\Forms\QuoteForm::useChips( 'bogus', 3 ), 'unknown values act as auto' );
    }

    public function testQuoteStatuses()
    {
        $this->assertSame( 'draft', QuotePayload::status( [ 'status_id' => '1' ] ) );
        $this->assertSame( 'sent', QuotePayload::status( [ 'status_id' => 2 ] ) );
        $this->assertSame( 'approved', QuotePayload::status( [ 'status_id' => '3' ] ) );
        $this->assertSame( 'cancelled', QuotePayload::status( [ 'status_id' => '6' ] ) );
        $this->assertSame( 'expired', QuotePayload::status( [ 'status_id' => '-1' ] ) );
        $this->assertSame( 'deleted', QuotePayload::status( [ 'status_id' => '3', 'is_deleted' => true ] ) );
    }

    public function testTagMatchIgnoresCaseOtherTypesAndDeletedTags()
    {
        $tags = [
            [ 'id' => 'T0', 'name' => 'Web', 'entity_type' => 'App\\Models\\Invoice' ],
            [ 'id' => 'T1', 'name' => 'Web', 'entity_type' => 'App\\Models\\Quote', 'is_deleted' => true ],
            [ 'id' => 'T2', 'name' => 'Website', 'entity_type' => 'App\\Models\\Quote' ],
            [ 'id' => 'T3', 'name' => 'web', 'entity_type' => 'App\\Models\\Quote' ],
        ];
        $this->assertSame( 'T3', TagManager::match( $tags, 'Web' ) );
        $this->assertNull( TagManager::match( $tags, 'Other' ) );
    }

    public function testTagValidationErrorsAreRecognised()
    {
        $this->assertTrue( QuoteCreator::tagError( [ 'tags.0' => [ 'invalid' ] ] ) );
        $this->assertFalse( QuoteCreator::tagError( [ 'client_id' => [ 'required' ] ] ) );
    }

    public function testTagsAreSkippedBelowTheTagsVersion()
    {
        $manager = new TagManager( new \InvoiceNinja\Core\Options() );
        $client  = new \InvoiceNinja\Api\HttpClient( 'https://in.example.com', 'token' );
        $this->assertSame( [], $manager->ids( $client, [ 'Web' ], '5.13.24' ) );
        $this->assertSame( [], $this->requests );
    }

    public function testTheMinimumAndMaximumTimeComeFromTheSignedTokenNotTheBrowser()
    {
        $now = 1800000000;
        $this->assertSame( 'too_fast', \InvoiceNinja\Forms\QuoteForm::age( $now - 1, 3, $now ) );
        $this->assertSame( 'ok', \InvoiceNinja\Forms\QuoteForm::age( $now - 3, 3, $now ) );
        $this->assertSame( 'ok', \InvoiceNinja\Forms\QuoteForm::age( $now - \InvoiceNinja\Forms\QuoteForm::MAX_AGE, 3, $now ) );
        $this->assertSame( 'expired', \InvoiceNinja\Forms\QuoteForm::age( $now - \InvoiceNinja\Forms\QuoteForm::MAX_AGE - 1, 3, $now ), 'a token from a page cached days ago' );
        $this->assertSame( 'too_fast', \InvoiceNinja\Forms\QuoteForm::age( $now + 60, 3, $now ), 'a time in the future' );

        $token = FormConfig::sign( [ 'fields' => [] ], $now, str_repeat( 'k', 64 ) );
        $this->assertSame( $now, FormConfig::verify( $token, str_repeat( 'k', 64 ) )['time'], 'the render time is signed' );
        $this->assertNull( FormConfig::verify( $token, str_repeat( 'j', 64 ) ) );
    }

    public function testTheSpamTrapIsTheCheckoutsNotWebsite()
    {
        $this->assertTrue( \InvoiceNinja\Forms\QuoteForm::trapped( [ 'in_leave_empty' => 'http://spam.example' ] ) );
        $this->assertTrue( \InvoiceNinja\Forms\QuoteForm::trapped( [ 'in_leave_empty' => [ 'x' ] ] ), 'not a plain value' );
        $this->assertFalse( \InvoiceNinja\Forms\QuoteForm::trapped( [ 'in_leave_empty' => ' ' ] ) );
        $this->assertFalse( \InvoiceNinja\Forms\QuoteForm::trapped( [] ), 'a missing trap counts as empty' );
        $this->assertFalse( \InvoiceNinja\Forms\QuoteForm::trapped( [ 'website' => 'https://jane.example' ] ), 'an autofilled "website" field keeps the lead' );
    }

    public function testOwnQuestionsAreCleanedAndAnswered()
    {
        $config = FormConfig::fromAttributes( [ 'questions' => [
            [ 'label' => 'Seats', 'type' => 'number', 'required' => true, 'field' => 2 ],
            [ 'label' => ' ', 'type' => 'text' ],
            [ 'label' => 'Plan', 'type' => 'select', 'options' => "Basic\n\nPro\nPro", 'field' => 2 ],
            [ 'label' => 'Empty', 'type' => 'select', 'options' => '' ],
            [ 'label' => 'Odd', 'type' => 'file' ],
            'junk',
        ] ], [ 'P1' ] );
        $this->assertSame( [ 'Seats', 'Plan', 'Odd' ], array_column( $config['questions'], 'label' ), 'no label, or a dropdown without choices: left out' );
        $this->assertSame( [ 'Basic', 'Pro' ], $config['questions'][1]['options'] );
        $this->assertSame( [ 2, 0, 0 ], array_column( $config['questions'], 'field' ), 'a custom field holds one answer' );
        $this->assertSame( 'text', $config['questions'][2]['type'] );

        $base = [ 'email' => 'a@b.co', 'first_name' => 'A', 'message' => 'Hi' ];
        $this->assertSame( [ 'q1', 'q2' ], array_keys( FormConfig::validate( $config, $base + [ 'q2' => 'Gold' ] )['errors'] ), 'required, and only the listed choices' );
        $this->assertSame( [ 'q1' ], array_keys( FormConfig::validate( $config, $base + [ 'q1' => 'many' ] )['errors'] ) );
        $ok = FormConfig::validate( $config, $base + [ 'q1' => '25', 'q2' => 'Pro' ] );
        $this->assertSame( [], $ok['errors'] );
        $this->assertSame( [ [ 'label' => 'Seats', 'value' => '25', 'field' => 2 ], [ 'label' => 'Plan', 'value' => 'Pro', 'field' => 0 ] ], $ok['answers'] );

        $this->assertStringContainsString( "Seats: 25\nPlan: Pro\n", QuotePayload::privateNotes( 'm', [ 'answers' => $ok['answers'] ], [], 'shop.example.com' ) );
        $body = QuotePayload::quoteBody( 'C1', '', 'Ref: m', [], [], $ok['answers'] );
        $this->assertSame( '25', $body['custom_value2'] );
        $this->assertArrayNotHasKey( 'custom_value1', $body );
    }

    public function testTheLargestFormStillFitsItsSignedToken()
    {
        $choices   = array_map( static fn( int $n ): string => str_repeat( '席', 76 ) . $n, range( 100, 130 ) );
        $questions = array_fill( 0, 12, [ 'label' => str_repeat( '数', 200 ), 'type' => 'select', 'options' => implode( "\n", $choices ) ] );
        $config    = FormConfig::fromAttributes( [ 'questions' => $questions ], array_map( static fn( int $n ): string => 'PRODUCT' . $n, range( 1, 100 ) ) );
        $this->assertCount( FormConfig::MAX_QUESTIONS, $config['questions'] );
        $token = FormConfig::sign( $config, 1800000000, str_repeat( 'k', 64 ) );
        $this->assertSame( $config, FormConfig::verify( $token, str_repeat( 'k', 64 ) )['config'] );
    }

    public function testNotSureYetOnlyCountsOnItsOwn()
    {
        $config = FormConfig::fromAttributes( [ 'productMultiple' => true ], [ 'P1', 'P2' ] );
        $base   = [ 'email' => 'a@b.co', 'first_name' => 'A', 'message' => 'Hi' ];
        $this->assertSame( 'P1,P2', FormConfig::validate( $config, $base + [ 'product' => [ 'P1', FormConfig::NOT_SURE, 'P2' ] ] )['values']['product'] );
        $this->assertSame( FormConfig::NOT_SURE, FormConfig::validate( $config, $base + [ 'product' => [ FormConfig::NOT_SURE ] ] )['values']['product'] );
    }
}
