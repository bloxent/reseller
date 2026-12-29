# Reseller

Your customers sell servers to customers of their own, under their own name. Each of them builds a shop window: name, logo, colours and address of a panel, seen
live while it is built. The people they sell to see that panel, and not whose it really is.

Made by [Zrzur](https://zrzur.com), part of [Bloxent](https://github.com/bloxent): extensions and a new look for Pterodactyl v2.

## What you get

- **A share for a seller.** Memory, processor, disk, number of servers, ports, databases and backups, the eggs they may sell and the nodes that are used. Change
  it, pause it, pause it with all its servers, or end it. Always counted from the servers as they are.
- **Customers.** The seller invites them by letter; the person chooses a password and is in. Notes only the seller reads. Somebody a customer lets onto a server
  becomes a guest of the same seller.
- **Servers inside the share.** For a customer or for the seller, from a plan or in an own size, with the settings of the egg the panel shows to owners. Change
  size and name, pause with a reason the customer reads, open, delete. What each one uses at this moment, and what is left of the share.
- **Plans of the seller's own.** A size with a name, for some kinds of servers or for all.
- **The shop window.** Name, logo, icon, two colours, contact and a text for the help page. Beside it sign-in, panel and letter as they will look, light and
  dark, wide and on a phone. Every text stays readable whatever colours are chosen.
- **An own address.** The seller proves a domain with a TXT record and points it to the panel. The sign-in page, all pages and the links in letters are there in
  their name. Only they and their customers can sign in there.
- **Letters in the seller's name.** Invitation, new password, access to a server, installed, paused, open again, deleted, and messages the seller writes to all
  or some customers.
- **A log** of what was done, by the seller, by you, or by itself.
- **For administrators.** All sellers with what they have taken, what your web server and your nodes need for own addresses, and which of your other extensions
  the customers of a seller see. You can keep a single server of a share paused, and you say yes or no to every own address.

In English, Arabic, German, French, Spanish, Russian and Chinese.

There is no payment in it. What a seller asks of their customers, and you of the seller, is settled elsewhere.

## Every feature in pictures

The people, sellers and servers in the pictures are made up. The look is our theme Roost; without it the pages take the colours of your panel.

### Build the shop window

Name, logo and two colours. Beside them the panel as customers will see it, while you choose.

![The page of a seller: fields for name, logo and colours, beside them the sign-in page in these colours](art/page.webp)

### Letters, too

The invitation in the look of the seller, light or dark, wide or on a phone.

![The same page with an invitation as customers get it](art/letter.webp)

### An address of their own

Customers sign in at the domain of the seller.

![The sign-in page at play.nordlicht.test with the logo and colours of the seller](art/sign.webp)

### What customers see

Their servers under the name of the seller.

![The start page of a customer in green with the logo of the seller](art/home.webp)

### Help and news

Where to reach the seller, why a server is paused, and what the seller has written.

![The help page of a customer](art/help.webp)

### Servers inside the share

For customers or for the seller, with what each uses at this moment.

![The list of servers of a seller](art/servers.webp)

### Make a server

A plan or an own size. The bars show what is left afterwards.

![The dialog for a new server with two plans and the share below](art/new.webp)

### One server

Change its size, pause it with a reason, open or delete it.

![The card of a server with its size and what it uses](art/server.webp)

### Customers

Invited by letter. Notes are only for the seller.

![The list of customers, two of them have not accepted yet](art/customers.webp)

### The share at a glance

Memory, processor, disk and more, always counted from the servers as they are.

![The overview of a seller with bars for each part of the share](art/share.webp)

### For administrators: all sellers

Who sells, how much they have and how much is taken.

![The page of the administrator with two sellers](art/sellers.webp)

### One seller

Change the share, pause it, end it, or keep a single server paused.

![The card of a seller for the administrator](art/seller.webp)

### Say yes to an address

With the lines for nginx or Caddy to copy.

![The page for own addresses with the lines for Caddy](art/addresses.webp)

### From the right in Arabic

The whole page is turned, letters too.

![The shop window of an Arabic seller, from right to left](art/arabic.webp)

### On a phone

The pages at the width of a hand.

![The servers of a seller on a phone](art/phone.webp)

## Install

In the panel: take the `.pteroext` file from the newest release, open Admin, Extensions, press Install, choose it and tick "Enable after install".

Or with [blx](https://github.com/bloxent/bloxent):

    blx install reseller

You need Pterodactyl v2. The scheduler and the queue of the panel have to run, as the panel itself needs them.

Then open Admin, Reseller and give somebody a share. They find "My customers" beside their account; their customers find "Help and news" there.

The panel takes the words in its menu from the package, so those stay English unless the extension
[Languages](https://github.com/bloxent/languages) is installed.

## Own addresses: what you do once

The seller enters the domain, a TXT record `_bloxent.<domain>` and an A, AAAA or CNAME record to your panel. Your part is under Admin, Reseller, Own addresses,
with the lines to copy:

1. **Web server and certificate.** With Caddy once for all sellers: it asks the panel at `/api/client/extensions/reseller/ask` whether a name was proved here, and only then gets a
   certificate. With nginx one block and one certificate for each address.
2. **Wings.** A page at another address may open the console and upload files only if that address stands under `allowed_origins` in the `config.yml` of the node.
   Restart Wings after that. The page shows which nodes do not know which address yet.

3. **Your yes.** An address opens only after you have approved that very name. Whoever has a domain can put a program of their own between the visitor and your
   panel and read all that is typed there, passwords too. No check from here can notice that, so approve only sellers you trust with it. You can switch the question
   off for all sellers: then every seller can open an address without asking you.

Every address is looked at again regularly. If it stops working, letters lead to the usual address until it is back, and you and the seller hear of it. When the TXT
record of a proved name has been missing for three days, the name is free again. Name servers that do not answer do not count.

## Who sees what

| | The seller | Their customers | Other sellers |
|---|---|---|---|
| Customers and servers of the seller | yes | only their own servers | no |
| Files and console of a customer's server | only if the customer gives access; at an own address see below | their own | no |
| Name of a node, other sellers, customers of the host | no | no | no |
| Name of your panel | yes | no | yes |

At an own address the seller holds the domain, so they are able to read passwords and all else that goes through it. What the table says about files and console is
kept by the panel, not by the domain.

This also holds for the panel's interface for programs, for refusals and for letters. A name or an address that belongs to somebody else gets the same answer as
one that does not exist.

An invitation looks the same whether the address has an account already or not: the same answer, the same line in the list ("not accepted yet") and in the log, and
the work that differs is done by the queue (a real one, `sync` does not keep this promise). If there is an account, its owner gets a short letter that the address cannot be used for the invitation. So a seller can
make a server for a customer only after the customer has accepted. A withdrawn invitation deletes the account only if this invitation made it and nobody has used it
since.

When a seller removes a customer, the account is deleted only if an invitation of this seller made it and it has no use elsewhere; signing in is no hindrance.
Otherwise the person is no longer their customer and the account stays. The dialog says beforehand which of the two happens, not why. What a customer had let a
removed person do on their servers stays until they take it back.

## With our other extensions

Reseller works alone. The customers of a seller do not see extensions that sell, write or tell something in your name: Shop, Creator, Support, News, Pages, Signup,
Plans, Mail and others, and any extension of somebody else that brings a page beside the account. You can switch each of them on or off.

| Extension | What happens |
|---|---|
| Roost | the seller's colours, name and logo take the place of yours; your sentences on the sign-in page, notices and links are left out |
| Mail | leaves letters to customers of a seller as the seller's letters are |
| Zrzur Bot | messages to sellers arrive in Zrzur; customers never get anything from your bot |
| Sign-in, Sign-up, Staff | hidden from customers until you switch them on; whoever signs in at a seller's address is checked again afterwards |
| Proxy | puts domains in front of servers and not in front of the panel, so the certificate for an own address comes from your web server |

For extensions that sell shares there is `Reseller\Offer`: give, change, pause and end a share from code. Our extension Shop does not use it yet, and the two were not
tried together.

## When it is switched off or removed

To take it away: `blx remove reseller`, or Remove on the page Extensions.

| | Servers and accounts | The seller's look and address | Shares, plans, messages, log |
|---|---|---|---|
| Switched off | stay and work | gone until it is on again; customers see your panel | kept |
| Removed | stay and work, and belong to you | gone | deleted |
| One share ended | stay and work, and belong to you | gone | deleted |

Servers that were paused stay paused. Open them in the panel if they should run. After a removal take the addresses of the sellers out of your web server, too: a
name that still leads there shows your panel.

## What is safe about it

- Who the seller is comes from who is signed in, never from a number in a request. Every customer, server, plan, picture and message is looked up inside the
  seller's own.
- The share is checked under a lock at the moment a server is made or changed. Two at once cannot take the same memory twice. "No limit" cannot be sold.
- A seller can never open what you have paused. A single server you keep paused stays so whoever paused it first, also after the share was stopped and opened again.
- An address is used only after the TXT record was found, the domain leads to your panel, the panel has answered there itself with a valid certificate,
  and you have approved the name.
  Names of the panel and of your nodes are refused.
- At a seller's address there are no pages and no programs' interface for administrators, and administrators cannot sign in there.
- Pictures are drawn anew by the panel, so nothing but a picture is kept. Colours are colours and nothing else. Everything typed is written as text in pages and
  letters.
- 60 invitations an hour and 10 messages a day for each seller, deleted ones included, and 6 letters a day about pausing one server.
- Letters to you, your staff and your own customers always lead to your panel, also when somebody asks for them at the address of a seller. An administrator is
  nobody's customer: whoever becomes one leaves the seller, and their servers leave the share.
- `/api/client/extensions/reseller/ask` says yes or no and nothing else. It has no limit, because all questions come from your one web server and strangers
  could use a limit up. An answer costs one look into an index. When Reseller is switched off or removed, the panel answers no to every name.
- Making and deleting a server, pausing and changing go through the panel's own actions. If a node does not answer, nothing is changed and the page says so.

## Limits

- The line "Bloxent by Zrzur" has to stay, also in the look of a seller. Where it is removed, the extension stops until it is back; the panel goes on. So a
  customer of a seller can see that Bloxent is used, but not whose panel it is.
- Whoever looks closely at the technology can still find the host: the address of a node in the connection to the console, in SFTP and in downloads, the IP
  address of the panel behind the domain, the sender and the mail server of a letter, the address of the panel inside the tokens for a node, and the
  names of the extensions in the source of a page. Neutral names for nodes help, and a sender address of their own for each seller.
- Until a seller has an address of their own, their customers sign in at your usual page, which shows your name. After signing in they see the seller's.
- Extensions that write finished pages as letters keep the look of those letters; only the sender's name changes. Extensions we do not know may name the host.
- Accounts you had before cannot become customers of a seller, and nobody is a customer of two sellers. Somebody of yours who is let onto a server of a seller sees
  your panel, as before.
- If you pause a server in the panel itself that the seller had paused already, the panel cannot tell the two apart, and the seller can open it. Use the switch
  "Keep paused" of the share for that. Opening a server in the panel itself ends the switch, too.
- The panel itself still says whether an address has an account in two places that are not ours: when somebody lets another person onto a server, and when they
  change their own address. The answer to an invitation needs a real queue: with `QUEUE_CONNECTION=sync` the time it takes would tell.
- reCAPTCHA keys hold for the domains entered at Google. Add each seller's address there.
- A panel comes with English only. Customers get letters in the language they were invited in; pages of the panel itself are in the languages your panel has.
- A server is made on the node with the most memory left that has a port. The seller cannot choose the node.

## What was tried

On a panel with MariaDB, Redis, a running queue and a real node (Wings 1.13.6), all on one computer:

- Servers made, installed, paused, opened, changed and deleted on the node. With Wings off nothing is changed and the page says so. While a backup is played back a
  server cannot be paused; a paused server that is installed anew is paused again when the node is done.
- 100 invitations accepted and withdrawn in the same moment: a customer or no account, never something between. Two sellers at the last room of a node, 20 times.
- An address of a seller behind Caddy, with a name server of our own: no certificate before the proof and the approval, then sign-in, pages, letters and new passwords
  there; moved, silent, given to another name, approval taken back while somebody was signed in, 5000 made-up names.
- Every page and dialog in a browser, wide and at 390, in English and Arabic, with and without Roost, and together with Mail, Creator, Sign-in, Sign-up and Staff.
- 300 customers and 300 servers of one seller: the page is answered in less than a fifth of a second.

Not tried: domains in the real internet, certificates from a public authority, an address behind Cloudflare, real mail servers and how letters look in the different
mail programs, more than one node.

## Outside calls

- DNS: the name servers of a seller's domain are asked for the records above.
- The seller's address itself is opened once per look, to see whether this panel answers there.

Nothing else. No tracking.

## Development

    npm install
    node ../node_modules/typescript/bin/tsc -p .
    node scripts/words.mjs
    npm run build
    bash tests/alone.sh            # units, panel, web, safety, in one container that is gone afterwards
    bash tests/alone.sh near       # beside Mail, Creator and Roost
    npx vitest run --config tests/vitest.config.mjs
    bash tests/run.sh <panel> <server>

`resources/lang` holds all words, one file for each group and language. `php/Palette.php` and `src/palette.ts` make the same colours; `tests/colours.json` keeps
them together.
