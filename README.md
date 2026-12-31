# Pay for Paymenter

Twenty-two payment providers in one extension, and every key is tried before the first customer sees it. Part of Bloxent, by Zrzur.

<!-- cover -->
![Pay for Paymenter: twenty-two ways to be paid](art/cover.png)
<!-- /cover -->

## The providers

| Where | Providers |
|---|---|
| Many countries | Revolut, Square, Paddle, Polar, GoCardless |
| India | Razorpay, Cashfree |
| Middle East and Africa | Tap, Paymob, Paystack |
| Turkey | iyzico, PayTR |
| Latin America | Mercado Pago, Webpay Plus |
| South East Asia | Midtrans, Tripay, Duitku, Xendit, HitPay, PayMongo |
| Cryptocurrency | CoinGate, NOWPayments |

For Bitcoin straight into your own wallet there is [BTCPay](https://github.com/bloxent/paymenter-btcpay).

## What it does

- **One place for all of them.** Add as many as you like, also the same provider twice with two accounts. Each one has its own name in the checkout.
- **Tried first.** When you save the keys, the shop asks the provider at once. If something is wrong, you read what, and customers do not see the entry until it works.
- **Only for whom it fits.** Show a provider only for certain currencies, from or up to an amount, or to customers of certain countries. Pix for Brazil, UPI for India, and nobody else has to look at it.
- **Refunds from the bill**, whole or in part, for eighteen of them. For Tripay, Duitku, CoinGate and NOWPayments you pay back in your account there.
- **The secrets stay in the shop.** They are stored encrypted and never go back to the browser.

## Why you can trust the numbers

- **A message is never proof.** Whatever arrives at the shop is only a reason to ask the provider directly. Only its own answer marks a bill as paid.
- **Amount and currency are compared.** Another currency books nothing and is shown to you. Less than the bill is written down as what it is.
- **It counts once.** The same message ten times, or a customer who presses back and forward, changes nothing.
- **Nothing gets lost.** If no message comes, the shop asks by itself: every minute at first, later less often, for ten days.

<!-- pictures -->
## In pictures

### Your providers at a glance

Each one says whether it works, what came in, and which address it wants to know.

![The providers of a shop with their state](art/mine.webp)

### Twenty-two to choose from

Sorted by where your customers live, with the money each one takes.

![The list of providers by region](art/add.webp)

### Tried before a customer sees it

Paste the keys and save. The shop asks the provider at once and says in words what is wrong.

![The form for the keys of a provider](art/form.webp)

### Every payment, and where it stands

Paid, on its way, or given up. What looks odd is asked again with one press.

![The list of payments with their state](art/payments.webp)

<!-- /pictures -->

## Put it in

<!-- way -->
The short way is one press on our page [Bloxent](https://github.com/bloxent/paymenter-bloxent), or `blx shop install pay` on the command line. By hand:
<!-- /way -->

1. Put the folder `BloxentPay` into `extensions/Gateways` of your Paymenter.
2. Under Administration, Gateways, make a new gateway, choose `BloxentPay`, call it Pay and save. This first entry is only the switch, customers do not see it.
3. Open Administration, Pay, Add a provider. Choose one, paste the keys, save and test.
4. If the entry shows a webhook address, put it in at the provider. Without it payments arrive up to a minute later.

## Good to know

- Your shop needs an address with https. Most providers send nobody back to anything else.
- PayTR and NOWPayments tell the shop which payment belongs to the bill, so the shop has to be reached from the internet.
- Paddle opens on a page of your shop. Let the address of the shop be approved at Paddle first. Paddle and Polar sell in their own name; ask them whether they take what you sell.
- iyzico wants an identity number for every buyer, Cashfree and Paymob a phone number. You can set what is sent when a customer has none.
- Recurring bills are paid by the customer each time. Saved cards are not part of it.
- Not in it: Tebex, because prices of a shop need their approval there first. Lemon Squeezy, because it closes in 2027. OxaPay, CCAvenue, PayU, Paysera, Flutterwave and Pay4bit, because we could not read an official description that we would build payments on.

## Tried, and not tried

Tried: every provider against a rebuilt one, with what the shop sends, every state, wrong amounts and currencies, repeated and false messages, and refunds. Every provider was also asked at its real address with a wrong key, and each refused it. At Transbank a real page for paying was opened in the public test environment, and the way back to the shop was walked.

Not tried: a payment that was really paid, with any of them, and a real refund, because we have no merchant accounts there. The page of Paddle was not opened with a real account. Please make a small payment and a refund yourself before you tell your customers. If something is odd, [write to us](https://github.com/bloxent/paymenter-pay/issues).

## Tests

`tests/run.sh <container>` runs them in a local Paymenter and rolls everything back. `tests/hosts.php` asks the real providers with wrong keys.

Bloxent by Zrzur. See `LICENSE`.
