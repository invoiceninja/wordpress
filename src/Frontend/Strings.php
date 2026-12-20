<?php
/**
 * Translated strings for the store script.
 *
 * @package InvoiceNinja
 */

declare(strict_types=1);

namespace InvoiceNinja\Frontend;

/**
 * Translated on the server and passed to store.js, so the front end needs no wp-i18n.
 * Placeholders use %s / %d / %1$s like sprintf.
 */
final class Strings {

	/**
	 * All strings, by key.
	 *
	 * @return array<string, string>
	 */
	public static function all(): array {
		return array(
			/* translators: %s: product name */
			'added'            => __( '%s added to cart', 'invoiceninja' ),
			'viewCart'         => __( 'View cart', 'invoiceninja' ),
			'checkout'         => __( 'Checkout', 'invoiceninja' ),
			'yourCart'         => __( 'Your cart', 'invoiceninja' ),
			'cartEmpty'        => __( 'Your cart is empty.', 'invoiceninja' ),
			'browse'           => __( 'Browse the shop', 'invoiceninja' ),
			'close'            => __( 'Close', 'invoiceninja' ),
			'closeCart'        => __( 'Close cart', 'invoiceninja' ),
			'photo'            => __( 'Photo', 'invoiceninja' ),
			'previousPhoto'    => __( 'Previous photo', 'invoiceninja' ),
			'nextPhoto'        => __( 'Next photo', 'invoiceninja' ),
			'actualSize'       => __( 'Actual size', 'invoiceninja' ),
			'remove'           => __( 'Remove', 'invoiceninja' ),
			/* translators: %s: product name */
			'removeItem'       => __( 'Remove %s', 'invoiceninja' ),
			/* translators: %s: product name */
			'oneMore'          => __( 'One more %s', 'invoiceninja' ),
			/* translators: %s: product name */
			'oneFewer'         => __( 'One fewer %s', 'invoiceninja' ),
			'quantity'         => __( 'Quantity', 'invoiceninja' ),
			/* translators: %d: maximum quantity */
			'max'              => __( 'Max %d', 'invoiceninja' ),
			/* translators: %s: price */
			'each'             => __( '%s each', 'invoiceninja' ),
			'subtotal'         => __( 'Subtotal', 'invoiceninja' ),
			'tax'              => __( 'Tax', 'invoiceninja' ),
			'taxLater'         => __( 'Added on the payment page', 'invoiceninja' ),
			'taxAddress'       => __( 'Added on the payment page, based on your address', 'invoiceninja' ),
			'taxIncluded'      => __( 'Included in the prices', 'invoiceninja' ),
			'chooseCountry'    => __( 'Choose your country', 'invoiceninja' ),
			'taxHelp'          => __( 'We need these to work out the tax.', 'invoiceninja' ),
			'cantTake'         => __( "We can't take this order online", 'invoiceninja' ),
			'cantTakeText'     => __( "Nothing has been charged. Please contact us and we'll sort it out.", 'invoiceninja' ),
			'contactUs'        => __( 'Contact us', 'invoiceninja' ),
			'total'            => __( 'Total', 'invoiceninja' ),
			'orderSummary'     => __( 'Order summary', 'invoiceninja' ),
			'editCart'         => __( 'Edit cart', 'invoiceninja' ),
			'continueShop'     => __( 'Continue shopping', 'invoiceninja' ),
			'email'            => __( 'Email', 'invoiceninja' ),
			'firstName'        => __( 'First name', 'invoiceninja' ),
			'lastName'         => __( 'Last name', 'invoiceninja' ),
			'phone'            => __( 'Phone', 'invoiceninja' ),
			'optional'         => __( '(optional)', 'invoiceninja' ),
			'country'          => __( 'Country', 'invoiceninja' ),
			'postcode'         => __( 'Postcode', 'invoiceninja' ),
			'continue'         => __( 'Continue', 'invoiceninja' ),
			'nextCode'         => __( "Next, we'll email you a 6-digit code to confirm it's you. Then you'll pay on our secure payment page.", 'invoiceninja' ),
			'haveAccount'      => __( 'Already have an account?', 'invoiceninja' ),
			'logIn'            => __( 'Log in', 'invoiceninja' ),
			'loginRequired'    => __( 'Log in to place your order. Your cart is saved while you do.', 'invoiceninja' ),
			'placeOrder'       => __( 'Place order', 'invoiceninja' ),
			'checkEmail'       => __( 'Check your email', 'invoiceninja' ),
			/* translators: %s: email address */
			'codeSent'         => __( 'We sent a 6-digit code to %s.', 'invoiceninja' ),
			'codeWhy'          => __( "It confirms it's you and keeps your invoices private.", 'invoiceninja' ),
			'change'           => __( 'Change', 'invoiceninja' ),
			'code'             => __( '6-digit code', 'invoiceninja' ),
			'codeHelp'         => __( "Type or paste it. We'll place your order as soon as all 6 digits are in.", 'invoiceninja' ),
			'codeShort'        => __( 'Enter all 6 digits of the code.', 'invoiceninja' ),
			'remember'         => __( 'Remember this device for 30 days', 'invoiceninja' ),
			'rememberHint'     => __( '(untick on a shared computer)', 'invoiceninja' ),
			'confirmOrder'     => __( 'Confirm and place order', 'invoiceninja' ),
			/* translators: %s: time left, like 0:42 */
			'resendIn'         => __( 'You can ask for a new code in %s', 'invoiceninja' ),
			'resendNow'        => __( 'Not there? Check spam or promotions, or use another email.', 'invoiceninja' ),
			'resend'           => __( 'Resend code', 'invoiceninja' ),
			'useAnother'       => __( 'Not you? Use another email', 'invoiceninja' ),
			'placing'          => __( 'Placing your order…', 'invoiceninja' ),
			'welcomeBack'      => __( 'Welcome back', 'invoiceninja' ),
			/* translators: %s: email address */
			'remembered'       => __( 'This device is remembered for %s, so there is no code this time.', 'invoiceninja' ),
			'thanksPay'        => __( 'Thanks. Your order is ready to pay.', 'invoiceninja' ),
			'thanksReceived'   => __( "Thanks. We've received your order.", 'invoiceninja' ),
			/* translators: 1: order number, 2: invoice number */
			'orderLine'        => __( 'Order #%1$s · Invoice %2$s', 'invoiceninja' ),
			/* translators: %s: order number */
			'orderLineLater'   => __( 'Order #%s · Invoice to follow', 'invoiceninja' ),
			'payButton'        => __( 'Continue to secure payment', 'invoiceninja' ),
			'opensBilling'     => __( '(opens our billing system)', 'invoiceninja' ),
			'payLater'         => __( "We've also emailed this link to you. Paying later is fine: your order is saved.", 'invoiceninja' ),
			'linkSoon'         => __( "We'll email your payment link shortly, usually within a few minutes. Not there within an hour? Contact us.", 'invoiceninja' ),
			'inTouch'          => __( "We'll be in touch about payment. Nothing has been charged.", 'invoiceninja' ),
			'viewOrder'        => __( 'View your order', 'invoiceninja' ),
			'backToShop'       => __( 'Back to the shop', 'invoiceninja' ),
			/* translators: %s: order number */
			'waiting'          => __( 'Order #%s is waiting for payment', 'invoiceninja' ),
			'changeOrder'      => __( 'Change order', 'invoiceninja' ),
			/* translators: %s: order number */
			'changeConfirm'    => __( "Change your order? We'll cancel #%s and put its items back in your cart. You haven't been charged.", 'invoiceninja' ),
			'keepOrder'        => __( 'Keep order', 'invoiceninja' ),
			'cancelEdit'       => __( 'Cancel it and edit cart', 'invoiceninja' ),
			'yourOrder'        => __( 'Your order', 'invoiceninja' ),
			'statusQueued'     => __( 'Received', 'invoiceninja' ),
			'statusAwaiting'   => __( 'Waiting for payment', 'invoiceninja' ),
			'statusPaid'       => __( 'Paid', 'invoiceninja' ),
			'statusCancelled'  => __( 'Cancelled', 'invoiceninja' ),
			'cancelledText'    => __( "This order was cancelled and its payment link no longer works. You haven't been charged for it.", 'invoiceninja' ),
			'paidText'         => __( 'Thanks! Your receipt is on its way.', 'invoiceninja' ),
			'checking'         => __( 'Checking your payment…', 'invoiceninja' ),
			'notYet'           => __( "Your payment isn't showing yet. Card payments usually appear within a minute; bank transfers can take a few days. We'll email you when it arrives.", 'invoiceninja' ),
			'checkAgain'       => __( 'Check again', 'invoiceninja' ),
			'setPassword'      => __( 'Save your details', 'invoiceninja' ),
			'setPasswordText'  => __( 'Set a password to see your orders and invoices in one place.', 'invoiceninja' ),
			'findOrder'        => __( 'Find my order', 'invoiceninja' ),
			'findIntro'        => __( "That link didn't open an order. Enter your order number and email, and we'll send you a fresh link.", 'invoiceninja' ),
			'orderNumber'      => __( 'Order number', 'invoiceninja' ),
			'orderNumberHint'  => __( "It's in your order email.", 'invoiceninja' ),
			'emailLink'        => __( 'Email me the link', 'invoiceninja' ),
			'linkOnWay'        => __( 'Link on its way', 'invoiceninja' ),
			'findSent'         => __( "If that order exists, we've emailed its link to that address. It can take a minute or two.", 'invoiceninja' ),
			/* translators: %s: order number */
			'bannerWaiting'    => __( 'Order #%s is waiting for payment.', 'invoiceninja' ),
			/* translators: %s: order number */
			'bannerPaid'       => __( 'Thanks! Order #%s is paid.', 'invoiceninja' ),
			'hide'             => __( 'Hide this message', 'invoiceninja' ),
			'error'            => __( 'Something went wrong. Please try again.', 'invoiceninja' ),
			'offline'          => __( "We couldn't reach the site. Check your connection and try again.", 'invoiceninja' ),
			'loadingCart'      => __( 'Loading your cart…', 'invoiceninja' ),
			/* translators: %d: how many can be bought */
			'onlyAvailable'    => __( 'Only %d available.', 'invoiceninja' ),
			'accountEmail'     => __( 'Orders use the email on your account.', 'invoiceninja' ),
			'codeRecent'       => __( 'We sent you a code a moment ago. Check your email, including spam, or wait to ask for a new one.', 'invoiceninja' ),
			'tryAgain'         => __( 'Try again', 'invoiceninja' ),
			'unavailable'      => __( 'Online ordering is temporarily unavailable', 'invoiceninja' ),
			'unavailableText'  => __( 'Your cart is saved. Please try again later, or contact us to order.', 'invoiceninja' ),
			'soldOut'          => __( 'Sold out', 'invoiceninja' ),
			'items'            => __( 'items', 'invoiceninja' ),
			'cart'             => __( 'Cart', 'invoiceninja' ),
			'oneItem'          => __( '1 item', 'invoiceninja' ),
			/* translators: %s: number of items in the cart */
			'manyItems'        => __( '%s items', 'invoiceninja' ),
			'accountCodeHelp'  => __( 'Type or paste it. We confirm your email as soon as all 6 digits are in.', 'invoiceninja' ),
			'accountLogin'     => __( 'Log in to see your invoices and payments.', 'invoiceninja' ),
			'confirmTitle'     => __( 'Confirm your email once', 'invoiceninja' ),
			/* translators: %s: email address */
			'confirmText'      => __( "We'll email a 6-digit code to %s. After that, your invoices appear here.", 'invoiceninja' ),
			/* translators: %s: email address */
			'confirmBack'      => __( "We'll email a 6-digit code to %s. After that, we'll take you back to finish your order.", 'invoiceninja' ),
			'sendCode'         => __( 'Send code', 'invoiceninja' ),
			'noHistory'        => __( 'Nothing here yet. Your invoices and payments appear here after your first order.', 'invoiceninja' ),
			'portalPassword'   => __( "You'll be asked for your billing portal password.", 'invoiceninja' ),
			'openPortal'       => __( 'Open billing portal', 'invoiceninja' ),
			'opensNewTab'      => __( '(opens in a new tab)', 'invoiceninja' ),
			'tabInvoices'      => __( 'Invoices', 'invoiceninja' ),
			'tabQuotes'        => __( 'Quotes', 'invoiceninja' ),
			'tabPayments'      => __( 'Payments', 'invoiceninja' ),
			'tabCredits'       => __( 'Credits', 'invoiceninja' ),
			'tabSubscriptions' => __( 'Subscriptions', 'invoiceninja' ),
			'colNumber'        => __( 'Number', 'invoiceninja' ),
			'colDate'          => __( 'Date', 'invoiceninja' ),
			'colDue'           => __( 'Due', 'invoiceninja' ),
			'colAmount'        => __( 'Amount', 'invoiceninja' ),
			'colBalance'       => __( 'Balance', 'invoiceninja' ),
			'colStatus'        => __( 'Status', 'invoiceninja' ),
			'colPlan'          => __( 'Plan', 'invoiceninja' ),
			'colNext'          => __( 'Next bill', 'invoiceninja' ),
			'pay'              => __( 'Pay', 'invoiceninja' ),
			'pdf'              => __( 'PDF', 'invoiceninja' ),
			'view'             => __( 'View', 'invoiceninja' ),
			'changePlan'       => __( 'Change plan', 'invoiceninja' ),
			'paymentMethod'    => __( 'Payment method', 'invoiceninja' ),
			'cancelPlan'       => __( 'Cancel', 'invoiceninja' ),
			'cancelContact'    => __( 'To cancel, contact us.', 'invoiceninja' ),
			'nothingTab'       => __( 'Nothing to show.', 'invoiceninja' ),
			'portalDown'       => __( 'Your invoices are temporarily unavailable. Please try again later.', 'invoiceninja' ),
			'verified'         => __( 'Thanks, your email is confirmed.', 'invoiceninja' ),
			'payInvoiceTitle'  => __( 'Pay an invoice', 'invoiceninja' ),
			'invoiceNumber'    => __( 'Invoice number', 'invoiceninja' ),
			'payInvoiceSend'   => __( 'Email me the payment link', 'invoiceninja' ),
			'payInvoiceSent'   => __( "If that invoice is open and the email matches, we've emailed its payment link. It can take a minute or two.", 'invoiceninja' ),
			// Account block: header, Balance due, tabs, rows and empty tabs.
			/* translators: %s: email address */
			'signedInAs'       => __( 'Signed in as %s', 'invoiceninja' ),
			'signOut'          => __( 'Sign out', 'invoiceninja' ),
			'billingPortal'    => __( 'Billing portal', 'invoiceninja' ),
			'accountTabs'      => __( 'Account sections', 'invoiceninja' ),
			'balanceDue'       => __( 'Balance due', 'invoiceninja' ),
			'allPaid'          => __( 'All paid', 'invoiceninja' ),
			/* translators: %s: amount */
			'payAmount'        => __( 'Pay %s', 'invoiceninja' ),
			/* translators: %s: invoice number */
			'payNumber'        => __( 'Pay invoice %s', 'invoiceninja' ),
			'payInPortal'      => __( 'Pay in billing portal', 'invoiceninja' ),
			'colValid'         => __( 'Valid until', 'invoiceninja' ),
			'colActions'       => __( 'Actions', 'invoiceninja' ),
			/* translators: %s: store order number */
			'orderRef'         => __( 'Order %s', 'invoiceninja' ),
			/* translators: %s: invoice number */
			'docInvoice'       => __( 'Invoice %s', 'invoiceninja' ),
			/* translators: %s: quote number */
			'docQuote'         => __( 'Quote %s', 'invoiceninja' ),
			/* translators: %s: credit number */
			'docCredit'        => __( 'Credit %s', 'invoiceninja' ),
			/* translators: %s: payment number */
			'docPayment'       => __( 'Payment %s', 'invoiceninja' ),
			'emptyInvoices'    => __( 'No invoices yet', 'invoiceninja' ),
			'hintInvoices'     => __( 'Your invoices will appear here.', 'invoiceninja' ),
			'emptyQuotes'      => __( 'No quotes yet', 'invoiceninja' ),
			'hintQuotes'       => __( 'Quotes we send you will appear here.', 'invoiceninja' ),
			'requestQuote'     => __( 'Request a quote', 'invoiceninja' ),
			'emptyPayments'    => __( 'No payments yet', 'invoiceninja' ),
			'hintPayments'     => __( 'Payments you make will appear here.', 'invoiceninja' ),
			'emptyCredits'     => __( 'No credits', 'invoiceninja' ),
			'hintCredits'      => __( 'Credits on your account will appear here.', 'invoiceninja' ),
			'emptySubs'        => __( 'No subscriptions', 'invoiceninja' ),
			'hintSubs'         => __( 'Your subscriptions will appear here.', 'invoiceninja' ),
			// Cart, checkout steps, Order Status and the Mini Cart drawer (store.js). payAmount and balanceDue are above.
			/* translators: %s: product name */
			'removed'          => __( '%s removed.', 'invoiceninja' ),
			'undo'             => __( 'Undo', 'invoiceninja' ),
			/* translators: %s: product name */
			'undoRemove'       => __( 'Put %s back in the cart', 'invoiceninja' ),
			/* translators: %s: product name */
			'restored'         => __( '%s is back in your cart.', 'invoiceninja' ),
			'taxOnPayment'     => __( 'Calculated on the payment page', 'invoiceninja' ),
			'taxIncludedLabel' => __( 'Tax included', 'invoiceninja' ),
			'adjustments'      => __( 'Discounts and other charges', 'invoiceninja' ),
			'paidSoFar'        => __( 'Paid', 'invoiceninja' ),
			'stepContact'      => __( 'Contact', 'invoiceninja' ),
			'stepDelivery'     => __( 'Delivery address', 'invoiceninja' ),
			'stepConfirm'      => __( 'Confirm your email', 'invoiceninja' ),
			'stepPayment'      => __( 'Payment', 'invoiceninja' ),
			/* translators: 1: current step number, 2: number of steps */
			'stepOf'           => __( 'Step %1$d of %2$d', 'invoiceninja' ),
			'edit'             => __( 'Edit', 'invoiceninja' ),
			/* translators: %s: step name, like Contact */
			'editStep'         => __( 'Edit %s', 'invoiceninja' ),
			'showSummary'      => __( 'Show order summary', 'invoiceninja' ),
			'address1'         => __( 'Address', 'invoiceninja' ),
			'address2'         => __( 'Apartment, suite, etc.', 'invoiceninja' ),
			'city'             => __( 'Town or city', 'invoiceninja' ),
			'region'           => __( 'State or region', 'invoiceninja' ),
			'taxFromDelivery'  => __( 'Work out the tax from this address', 'invoiceninja' ),
			'taxAddressTitle'  => __( 'Billing country for tax', 'invoiceninja' ),
			/* translators: %s: email address */
			'codeEnter'        => __( 'Enter the 6-digit code we sent to %s.', 'invoiceninja' ),
			/* translators: %s: time left, like 0:42 */
			'resendCodeIn'     => __( 'Resend code in %s', 'invoiceninja' ),
			'codeResent'       => __( 'We sent a new code.', 'invoiceninja' ),
			'differentEmail'   => __( 'Use a different email', 'invoiceninja' ),
			'emailConfirmed'   => __( 'Email confirmed', 'invoiceninja' ),
			'required'         => __( 'Fill this in.', 'invoiceninja' ),
			'invalidEmail'     => __( 'Enter a valid email address.', 'invoiceninja' ),
			'checkField'       => __( 'Check this.', 'invoiceninja' ),
			/* translators: %s: order number */
			'savedAs'          => __( 'Your order is saved as #%s.', 'invoiceninja' ),
			'paySecure'        => __( "You'll pay on our secure payment page.", 'invoiceninja' ),
			'headWaiting'      => __( 'Your order is waiting for payment.', 'invoiceninja' ),
			/* translators: %s: the buyer's first name */
			'headPaidName'     => __( 'Thanks, %s. Your order is paid.', 'invoiceninja' ),
			'headPaid'         => __( 'Thanks. Your order is paid.', 'invoiceninja' ),
			'headCancelled'    => __( 'This order was cancelled.', 'invoiceninja' ),
			'receiptOnWay'     => __( 'Your receipt is on its way by email.', 'invoiceninja' ),
			/* translators: %s: date */
			'placedOn'         => __( 'Placed %s', 'invoiceninja' ),
			'progress'         => __( 'Order progress', 'invoiceninja' ),
			'stagePlaced'      => __( 'Placed', 'invoiceninja' ),
			'stageNotYet'      => __( 'Not yet', 'invoiceninja' ),
			'deliveryAddress'  => __( 'Delivery address', 'invoiceninja' ),
			'downloadInvoice'  => __( 'Download invoice', 'invoiceninja' ),
			/* translators: %s: invoice number */
			'downloadNumber'   => __( 'Download invoice %s (PDF)', 'invoiceninja' ),
			'needHelp'         => __( 'Need help with this order?', 'invoiceninja' ),
			/* translators: %s: order number */
			'helpSubject'      => __( 'Order #%s', 'invoiceninja' ),
			'keepShopping'     => __( 'Keep shopping', 'invoiceninja' ),
		);
	}
}
