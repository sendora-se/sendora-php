# Changelog

## 1.18.0

- Sendora now sends a message to its other recipients when some are on the
  stream's suppression list. Until now, the API refused the whole message. The
  new `suppressed` of `AcceptedEmail`, and of `AcceptedBatchItem` in a batch,
  lists each recipient that the message left out, with the `address` and the
  `reason`. Nothing else tells your app, so have it read the list.
- The mailer driver logs a warning for such a message, with its id and how many
  it left out. A Symfony app gets it in its log without any change.
- `recipient_suppressed` now means that every recipient is on the list.
- `suppressed` on a message of the log lists those that it left out, each a
  `SuppressedMessageRecipient` with its `kind` too. A search for a `recipient`
  also finds a message that left the address out.
- An answer that lacks `suppressed`, such as an older one in your tests, reads
  as an empty list.

## 1.17.0

- The API now refuses to erase an address that the account itself sends
  from, such as `info@example.com`. `$account->erasures->create()` then
  throws `ConflictException` with the new error code `address_is_sender`,
  `ErrorCode::AddressIsSender`.
- The new `allowSender: true` of `$account->erasures->create()` erases
  everything sent from such an address too. Nobody can bring that email
  back, so never pass it in a program that erases people by itself.
- `Erasure::$messages` counts the sent messages to or from the address. Until
  now, it counted those to it.
- The doc comments say that `from` in a search of received messages also
  finds those that name the address in another header, such as `Sender` or
  `Cc`.

## 1.16.4

- The mailer driver gives a file without a name the ending of its type, as
  SMTP submission does. So a PDF arrives as `bilaga-1.pdf`, and the
  recipient's computer can tell what opens it. Until now, the file was called
  `bilaga-1`. PDF, text, CSV, HTML, XML, JSON, ZIP, Office and OpenDocument
  files, the usual images and saved emails get an ending. A file that has a
  name keeps it.

## 1.16.3

- The mailer driver keeps the name that your app gives a file with Symfony's
  `setName()`. Until now, a file without a file name arrived as `bilaga-1`,
  whatever `setName()` said.
- The mailer driver also sends three kinds of email that failed until now, as
  SMTP submission does:
  - with the character NUL (U+0000) in the subject, a name, the tag, the
    metadata or a header. The driver leaves the character out
  - with a name of nothing but blanks, which counts as none
  - with a broken character, such as the half emoji that `substr()` can
    leave. It arrives as U+FFFD, the replacement character
- A direct call is as before. The API refuses a NUL in those fields, and the
  SDK throws for a string that is not UTF-8.
- The doc comments say what a `Feedback` event in a message's timeline is: a
  report from the receiver, whose kind stands in `details`. Only `abuse` and
  `fraud` are spam complaints. Until now, they called every such event one.

## 1.16.2

- The mailer driver leaves out a header without a value, as SMTP submission
  does. Until now, such a header failed the send.
- In a body that your app builds with `setBody()`, a text outside an
  `AlternativePart` stands in the HTML too, as over SMTP. A footer under the
  two versions is such a text. Until now, it went in the text version alone,
  so whoever read the HTML never saw it. If your app puts the two versions
  side by side in a `MixedPart`, the recipient now sees both. To show one of
  them, put the two in an `AlternativePart`.

## 1.16.1

- The doc comments and the README say what a cancel of a broadcast does now.
  It also stops the messages that wait at the mail server, and works on a
  `completed` broadcast while any of them waits. After it, `released` counts
  only the messages that had left. A message that it stopped has the status
  `failed`.
- They say that `tracking_unavailable` means that Sendora has withdrawn
  tracking from the account.
- The README says that a file from `embed()` that the HTML does not name
  arrives as an attachment, as one from `attach()` does. Sendora sees to it,
  in every version. No code changes.

## 1.16.0

- A domain can get a new DKIM key while its mail goes on. Create one with the
  new `domains->createNewDkimKey($domainId)`, and add the DNS record in
  `newDkim`. The old key signs until Sendora finds that record.
  `domains->deleteNewDkimKey($domainId)` drops a new key that still waits.
  An administrator can do both in the dashboard.
- Every sending domain in an answer has `newDkim` and `oldDkim`. An entry of
  `oldDkim` names the record of an earlier key, which may go after
  `keepUntil`.
- The `check` that `domains->verify()` answers has `newDkim`.

## 1.15.4

- The mailer driver shows each image that the HTML names by its file name or
  its content id, as SMTP submission does. Until now, three kinds went as
  plain attachments and left an empty place in the email:
  - an image from `attach()`
  - an image with `setContentId()` but without `asInline()`
  - an image from `embed()`, after a failover from a transport that had read
    the email
- An embedded image may have any file name. Until now, a space in the name
  failed the send, and a letter outside ASCII could make the email bounce.
- A text that says ISO-8859-1 keeps characters that only Windows-1252 has,
  such as € and curly quotes. Until now, they became control characters.
- A file keeps the charset that you give as a parameter of its
  `Content-Type` header.

## 1.15.3

- The mailer driver sends every part of a body that your app builds with
  `setBody()`, as SMTP submission does. Symfony's documentation puts a
  calendar beside the text this way. Until now, the driver read only what
  `text()`, `html()` and `attach()` set. So such a calendar was left out
  without an error, and an email that set neither text nor HTML failed.
- A `bcc()` address stays hidden in an email that Symfony has signed, as
  with DKIM. Until now, the driver put such an address in `to`, where the
  other recipients saw it. An address that a listener adds to the envelope
  goes to `bcc` too.

## 1.15.2

- The mailer driver sends a `text/calendar` file without a name as
  `invite.ics`, as SMTP submission does, so that a calendar app opens it.
  Until now, the file was called `bilaga-1`. A file that has a name keeps it.

## 1.15.1

- `inbound->get()`, `inbound->raw()` and `inbound->attachment()` throw
  `InvalidArgumentException` before any request if the message's id is
  `domains`. The API has another route there. No other call changes.

## 1.15.0

- The mailer driver follows Symfony's own tracking header, `X-Track`, as SMTP
  submission does. `TrackingHeader` and the option
  `framework.mailer.tracking` set it from Symfony 8.2 on. `opens=false`
  leaves out open tracking, and `clicks=false` click tracking. Until now,
  only the stream's switches counted, and the recipient got the header.
- The header can only turn tracking off. Where it says `true`, the stream's
  switches decide, as before. To track one email on a stream whose switches
  are off, set `X-Sendora-Track-Opens` or `X-Sendora-Track-Links` to `true`.
- The mailer driver keeps the charset of an attachment's type and drops its
  other parameters, as SMTP submission does. Until now, such a parameter
  failed the send, as with a calendar invitation typed
  `text/calendar; method=REQUEST`. The invitation still arrives with its
  method, which Sendora reads from the file.

## 1.14.1

- The doc comments of `MessageEvent`, `BouncedDetails` and
  `DeferredDetails` say whose words an event's text holds: the receiver's,
  or Sendora's when the receiver gave no reply. Those of `RecipientStatus`
  and `BouncedEvent` also name the bounces that no receiver gave, such as
  when Sendora finds no mail server for the domain.
- The doc comment of `hard` no longer says that the address is on the
  suppression list. A bounce from before you lifted the address does not
  put it back. No code changes.

## 1.14.0

- A domain's email can go over TLS or not at all. Set it with the new
  `domains->update($domainId, requireTls: true)`, or with
  `requireTls: true` in `domains->create()`. An email that the receiving
  mail server cannot take over TLS then bounces, and its address is not
  suppressed. An administrator can do the same in the dashboard.
- Every sending domain in an answer has `requireTls`. It is `false` unless
  somebody sets it.

## 1.13.0

- A server key can be made to only send. `servers->tokens->create()` takes
  `access: 'send_only'`, and `servers->create()` takes
  `tokenAccess: 'send_only'` for the server's first key. Without it, a key
  has full access to its server, as every key made before has. In the
  dashboard, choose between the two as you create the key.
- A send-only key sends email, batches and broadcasts, signs in to SMTP and
  reads its own server. Every other call with it fails with the new error
  code `send_only_key`, `ErrorCode::SendOnlyKey`.
- Every key in an answer has `access`, which never changes. The new enum
  `TokenAccess` lists its values.
- The doc comments of a suppression say which message its `messageId`
  names, and that its `createdAt` moves when a spam complaint or an
  unsubscribe replaces another reason.

## 1.12.0

- A server can be locked to chosen sending domains. `servers->create()` and
  `servers->update()` take `sendsFrom:` and `chosenDomains:`, and `update()`
  no longer needs `name:`. An administrator can do the same in the
  dashboard.
- Every server in an answer has `sendsFrom`, whose values the new enum
  `SendsFrom` lists, and `chosenDomains`.
- A send on a locked server from any other domain fails with the new error
  code `from_domain_not_allowed`, `ErrorCode::FromDomainNotAllowed`. The
  other new code, `domain_not_found`, `ErrorCode::DomainNotFound`, says that
  the account has no sending domain of a chosen name.
- `server->get()->sendingDomains` of a locked server lists the verified
  ones of its chosen domains. The doc comments say so, and that a test
  server may also send from any address at `simulator.sendora.se`.

## 1.11.5

- The README lists the three error codes that only an app connected
  through Sendora's MCP server meets, each a `PermissionDeniedException`,
  and names erasures among what an account key manages. The example in
  the doc comment of `streams->update()` names its stream in English. No
  call changes.

## 1.11.4

- The README's table of options calls the default for `httpClient` the
  built-in curl client. No call changes.

## 1.11.3

- The README says that `payment_required` means an unpaid invoice, a paused
  payment, or a plan that does not include broadcasts. It no longer names a
  first payment or an ended subscription, since an account with no
  subscription in force sends on Free. No call changes.

## 1.11.2

- The README, the skill and the package's description say that Sendora
  handles transactional email, broadcasts and inbound email, not
  transactional email alone. No call changes.

## 1.11.1

- The README, the skill and the doc comments say that a server holds up
  to ten live keys, so each system can have its own. The account still
  holds up to two. No call changes.

## 1.11.0

- `tokens->create()` and `tokens->revoke()` of `Sendora` are deprecated,
  since no server key creates or revokes a key any more. The API refuses
  both with `wrong_token_kind`, whatever the package's version. Use
  `servers->tokens` of `SendoraAccount`, or the dashboard.

## 1.10.0

- Two new error codes, each a `ConflictException` with `max`.
  `unverified_domain_limit`, the `ErrorCode` case `UnverifiedDomainLimit`,
  means that the account has as many unverified domains as it may.
  `webhook_limit`, the case `WebhookLimit`, means that the server has as
  many webhooks as it may.

## 1.9.1

- `WebhookVerifier::verify()` takes the same whitespace around a part of
  the `Sendora-Signature` header as the other SDKs do, such as a no-break
  space. Every header that Sendora sends verifies as before.
- The README says that an administrator creates an account key under
  Account › Account keys, the page's name in the dashboard. No call
  changes.

## 1.9.0

- A new error code, `daily_cap_reached`, with its `ErrorCode` case
  `DailyCapReached`. An account can have a daily cap, and the code means
  that its live servers have sent all of the day's emails. It is a
  `RateLimitException`, with `scope`, `cap`, `used` and `resetsAt`, and
  is not retried.
- A `ServerLimit`'s `period` can be `day`, the calendar day in UTC, with
  the `LimitPeriod` case `Day`.
- `payment_required` also means that the account's plan does not include
  broadcasts.
- `OwnServer`'s `inboundCap` is also `null` for an account whose plan
  includes no received mail.

## 1.8.0

- `Sendora\Mailer\Webhook\SendoraRequestParser` takes Sendora's webhooks
  in Symfony's Webhook component, from `symfony/webhook` 6.4 to 8.x. It
  checks each delivery's signature.
- The seven events about a message become Symfony's `MailerDeliveryEvent`
  and `MailerEngagementEvent`, with Sendora's message id as their id.
  Every other event becomes a `RemoteEvent` with its own name, so Symfony
  accepts it rather than answer 406. No call changes.

## 1.7.1

- The README and the skill say that `opened@` and
  `clicked@simulator.sendora.se` act out an open and a click on a test
  server's tracked mail. No call changes.

## 1.7.0

- The mailer driver reads `X-Sendora-Track-Opens` and `X-Sendora-Track-Links`
  as the send's `trackOpens` and `trackLinks`, as SMTP submission does. Each
  is `true` or `false`, in any case. Another value, an empty one, or both in
  headers of one name fail the send before anything goes out.

## 1.6.0

- `email->send()`, each message of `email->sendBatch()` and
  `broadcasts->send()` take `trackOpens` and `trackLinks`, which switch
  tracking on or off for that mail whatever its stream's switches say.
- Each `Stream` has `trackOpens` and `trackLinks`, its tracking switches,
  which an administrator moves in the dashboard.
- Two error codes, `ErrorCode::TrackingNotConfirmed` and
  `ErrorCode::TrackingUnavailable`, for a `true` before the account's first
  switch in the dashboard and where tracking is not open to the account.

## 1.5.1

- The README no longer says that tracking is not open to accounts. It says
  that an administrator switches tracking on for a stream in the dashboard.
  No call changes.

## 1.5.0

- A new event, `TrackingOptedOutEvent`, for `tracking_opted_out`: a recipient
  asked not to be tracked, through the link that `{{ tracking_opt_out_url }}`
  puts in your mail. `webhooks->create()` without `events` takes it.

## 1.4.0

- `$sendora->trackingOptOuts` manages a server's not-tracked list: `list()`,
  `listAll()`, `add()` and `delete()`. A `TrackingOptOut` names its `address`,
  which is `null` once an erasure has left only a keyed hash, and its `source`.

## 1.3.0

- Two events, `OpenedEvent` and `ClickedEvent`, for `opened` and `clicked`:
  a tracked copy's pixel loaded, or a tracked link was followed. A webhook
  gets them only if it names them, so `webhooks->create()` without `events`
  takes every other event.

## 1.2.0

- Each `MessageRecipient` has `tracked`, `opens`, `clicks`, `firstOpenAt` and
  `firstHumanOpenAt`.
- `messages->get()` returns `tracking`, a `MessageTracking` with
  `recordingOpens`, `recordingClicks` and `skipped`. Its timeline holds `Open`
  and `Click` events, each with its `tracking`.
- `broadcasts->get()` returns `BroadcastDetail`, a `Broadcast` with `opened`,
  `openedByPeople`, `clicked`, `clickedByPeople` and `links`.

## 1.1.0

- `SendoraAccount::$trackingDomains` adds, lists, reads, checks and removes
  tracking domains, with the types `TrackingDomain` and `TrackingDomainList`
  and five new error codes.

## 1.0.3

- The README says what `payment_required` means in each of its four cases:
  the first payment has not arrived, an invoice is unpaid, payment is
  paused, or the subscription has ended. No call changes.

## 1.0.2

- The docblocks of `LimitPeriod`, `ServerLimit`, `InboundCap` and
  `RefusedBatchItem` say what an account's month is. An account that pays
  by card counts a month from the day and time of its first payment, and
  any other account the calendar month in UTC. No call changes.

## 1.0.1

- The README says that a webhook event's constructor is outside the
  semver promise, as an answer's is, since a new property adds a
  parameter. No call changes.

## 1.0.0

- The first stable release. From 1.0.0 on, only a new major version
  breaks code written for the one before it: a renamed or removed
  method, argument or property, or a changed error code. A minor adds
  methods, arguments, properties, codes or events, and a patch fixes a
  bug. No call changes from 0.11.0.
- The README and the skill send a Laravel app to
  `sendora/sendora-laravel`.

## 0.11.0

- `ErrorCode::UnpaidLimitReached` is removed, since the API no longer
  returns `unpaid_limit_reached`. So are the properties `unpaidOre`,
  `limitOre` and `priceOre` of `SendoraException` and
  `RefusedBatchItem`. This breaks code that names any of them, so remove
  each use. A 402 is now always `payment_required`, which has no
  `retryAfter` and is never retried.

## 0.10.0

- The README, which is the package's page on Packagist, is the whole
  guide: every call, every error code and every event, with retries,
  webhooks, the Symfony Mailer transport, testing and logging.
- `skills/sendora/SKILL.md` is a short guide for coding agents, in the
  agent skill format.

## 0.9.0

- `Sendora\Mailer\SendoraTransport` sends Symfony's and Laravel's mail
  through the API, on `symfony/mailer` 6.4 or newer. The envelope says
  who gets each message, and the To, Cc and Bcc headers where each
  recipient shows. Symfony's `TagHeader` and `MetadataHeader`, or
  `X-Sendora-Tag` and `X-Sendora-Metadata-<key>`, give the tag and the
  metadata. `X-Sendora-Stream` picks the stream, and
  `X-Sendora-Idempotency-Key` the send's key. Reply-To, the thread's and
  the unsubscribe headers and every other `X-` header pass on. The sent
  message's id is Sendora's, and a failure is a `TransportException`
  whose previous is the SDK's exception.
- `Sendora\Mailer\SendoraTransportFactory` makes the transport from a
  DSN such as `sendora+api://KEY@default?stream=<stream id>`.

## 0.8.0

- `WebhookVerifier::verify()` checks a webhook delivery's signature and
  returns its event. It throws `WebhookVerificationException` for a
  missing, malformed or wrong signature, for one older or newer than the
  tolerance, and for a signed body that is no event.
- A class in `Sendora\Events` for each of the API's events, such as
  `DeliveredEvent`, `BouncedEvent` and `InboundEvent`, each extending
  `WebhookEvent`. An event that this release cannot read is an
  `UnknownEvent`, which keeps its payload.

## 0.7.0

- `$account->domains`: `create()` adds a sending domain with its own DKIM
  key and returns the two records to create. `verify()` looks them up
  now, `list()` reads every domain, `get()` one, and `delete()` removes
  one.
- `$account->erasures`: `create()` asks Sendora to erase a person from
  every server of the account, and `get()` reads the erasure back with
  its outcome.
- `SendingDomain`, `VerifiedDomain`, `DomainList`, `DomainCheck`,
  `CnameRecord`, `Erasure` and `ErasureStatus` in `Sendora\Types`. The
  SDK now makes every operation of the API.

## 0.6.0

- `SendoraAccount`, the client for an account key. It reads the key
  from `SENDORA_ACCOUNT_TOKEN` when not given, and takes the same
  settings as `Sendora`.
- `$account->servers`: `create()` makes a live or test server and
  returns its first key, shown this once. `list()` reads every server,
  `get()` one, `update()` renames one, and `delete()` removes one.
- `$account->servers->tokens`: `create()`, `list()`, `get()` and
  `revoke()` manage the keys of any of the account's servers.
- `Keys::isTestKey()` tells a test server's key from a live one's.
- `Server`, `CreatedServer` and `ServerList` in `Sendora\Types`.
  `var_dump()`, `print_r()` and `json_encode()` of a `CreatedServer`
  leave out its first key's value.

## 0.5.0

- `$sendora->inbound`: `search()` reads a page of the mail that the
  server's inbound streams received, and `searchAll()` walks every page.
  `get()` reads one message with its parties, headers, text and HTML.
  `raw()` downloads the message byte for byte, and `attachment()` one of
  its attachments.
- `$sendora->inboundDomains`: `create()` claims a domain for an inbound
  stream and returns the MX and TXT records to create. `verify()` looks
  them up now, `list()` reads every domain, `get()` one, and `delete()`
  removes one.
- `InboundMessage`, `InboundMessageDetail`, `InboundPage`,
  `InboundAddress`, `InboundAuthentication`, `InboundEnvelope`,
  `InboundHeader`, `InboundMessageAttachment`, `InboundDomain`,
  `VerifiedInboundDomain`, `InboundDomainList`, `InboundDomainCheck`,
  `MxRecord`, `TxtRecord`, `SpfVerdict`, `AuthVerdict`, `DmarcPolicy`,
  `ArcVerdict` and `RecordCheck` in `Sendora\Types`.

## 0.4.0

- `$sendora->webhooks`: `create()` registers a URL for the server's
  events and returns its signing secret, shown this once. `list()` reads
  every webhook, `get()` one, and `delete()` removes one.
  `deliveries()` reads a page of a webhook's deliveries,
  `deliveriesAll()` walks every page, and `replay()` queues one again.
  `createSecret()` adds a second signing secret, and `deleteSecret()`
  removes one, so that a secret can be rolled without a gap.
- `Webhook`, `CreatedWebhook`, `WebhookList`, `WebhookSecret`,
  `CreatedWebhookSecret`, `Delivery`, `DeliveryPage`, `WebhookEventName`,
  `InboundContent` and `DeliveryStatus` in `Sendora\Types`. `var_dump()`,
  `print_r()` and `json_encode()` of a `CreatedWebhook` or a
  `CreatedWebhookSecret` leave out the secret.

## 0.3.0

- `$sendora->suppressions`: `list()` reads a page of a stream's
  suppression list, and `listAll()` walks every page. `delete()` lifts a
  hard bounce or an entry made by hand, so that the server may send to
  the address again.
- `$sendora->tokens`: `create()` makes another key of the server and
  returns its value, shown this once. `list()` reads every key, `get()`
  one, and `revoke()` stops a key working at once.
- `$sendora->server`: `get()` reads the key's own server: its mode, its
  limits with their use, its inbound cap and the domains it may send
  from.
- `Suppression`, `SuppressionPage`, `Token`, `CreatedToken`, `TokenList`,
  `OwnServer`, `ServerLimit`, `InboundCap`, `SendableDomain`, `ServerMode`
  and `LimitPeriod` in `Sendora\Types`. `var_dump()`, `print_r()` and
  `json_encode()` of a `CreatedToken` leave out the key's value.

## 0.2.0

- `$sendora->streams`: `create()` adds a transactional, broadcast or
  inbound stream, `list()` reads every stream of the server, and `get()`
  one. `update()` renames a stream, or sets how long an inbound stream
  keeps received content, and `null` puts that back to the default.
  `archive()` stops a stream taking new messages.
- `$sendora->broadcasts`: `send()` stores a broadcast of up to 50,000
  messages under an idempotency key, each with its recipient's own
  unsubscribe link. `list()` reads a page of the server's broadcasts,
  `get()` one with its progress, and `cancel()` holds back the messages
  not yet handed over.
- `Stream`, `StreamList`, `StreamKind`, `AcceptedBroadcast`, `Broadcast`,
  `BroadcastPage` and `BroadcastStatus` in `Sendora\Types`.

## 0.1.0

- `Sendora`, the client for a server key. It reads the key from
  `SENDORA_API_TOKEN` and the address from `SENDORA_BASE_URL` when not
  given. It sends through curl, or through a PSR-18 client of your own,
  and repeats what is safe to repeat. `withOptions()` makes a copy with
  another timeout or retry count, over the same connection.
- `$sendora->email`: `send()` hands one message over for delivery, and
  `sendBatch()` up to 100, each under an idempotency key so that a retry
  never sends twice. A batch answers each message on its own, as an
  `AcceptedBatchItem` or a `RefusedBatchItem`.
- `$sendora->messages`: `get()` reads one message with its recipients,
  attachments and events. `search()` reads a page of the message log, and
  `searchAll()` walks every page.
- The answers of these calls in `Sendora\Types`, and the enums that list
  the values their fixed sets hold in this release.
- `SendoraException` and a class for each kind of failure under it,
  `ExceptionInterface` over everything the SDK throws, and `ErrorCode`,
  which lists the codes this release knows.
- `Attachment`, which encodes a file's bytes for a send.
