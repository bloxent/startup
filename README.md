# Startup

The start command of a server, taken apart into blocks. Each one says in plain words what it does, and what is wrong with it is shown before the start, not
after. A trial start goes back by itself when the server does not come up.

![The command of a Paper server in blocks, each with a sentence about what it does](art/blocks.webp)

Made by [Zrzur](https://zrzur.com), part of [Bloxent](https://github.com/bloxent): extensions and a new look for Pterodactyl v2.

## What you get

- **Blocks instead of a line.** Memory, garbage collector, flags, file, arguments of the game. For Java, Node, Python, Rust, ARK, Valheim, Source games,
  Terraria, Palworld and others. Change one, take it out, or add one from a list you can search.
- **Checked before the start.** Memory above the limit of the server, a flag this Java version does not know, two garbage collectors, a flag in the wrong
  place, a missing file, a port that is not yours, an unknown variable. Most of it is repaired with one press.
- **Trial start.** The server starts with the change. If it is not up in the time you chose, what worked before comes back by itself, with the reason from the
  log. Also when you have closed the browser.
- **Sets.** The well-known flags of Aikar as PaperMC publishes them, a set with ZGC, one for Velocity and a plain one, fitted to the memory and the Java
  version of the server, each with its source. Your own ones, and those of your administrators.
- **Variables of your own.** Beside those of the egg, for the program and in the command. Secret ones are never shown again.
- **Compare and go back.** What differs from the egg, everything that was changed and by whom, and the way back to each of it. The Docker image too.
- **For administrators.** Closed until you open it, with one switch for all eggs or for one. Then per egg: which blocks people may change, what is fixed, what is never allowed, whether a change goes out only as a trial. And a list
  of all servers that run something other than their egg says.

In English, Arabic, German, French, Spanish, Russian and Chinese.

## Every feature in pictures

### What is wrong is said before the start

Each block says what is wrong with it, and most of it is repaired with one press.

![Memory above the limit of the server, marked in red, with Repair beside it](art/checked.webp)

### Add a piece

![The list of pieces to add, searched for the word memory](art/add.webp)

### Sets made for your server

Fitted to its memory and its Java version, each with its source. What a set changes is shown before it is put in.

![The well-known sets, made for the memory of this server, each with its source](art/presets.webp)

![What the set for Paper changes, before it is put in](art/preset.webp)

### Try it first

The server starts with the change. If it does not come up in the time you chose, what worked before comes back by itself.

![The question before saving: try it first, or just save](art/decide.webp)

![A trial start that runs](art/trial.webp)

![A trial that held: the change stays](art/held.webp)

![A trial that went back, with the reason](art/back.webp)

### Variables of your own

![Variables of your own, one of them secret](art/variables.webp)

### Compare and go back

![What differs from the egg](art/compare.webp)

![Everything that was changed, with the way back](art/record.webp)

### For administrators

![The rules for administrators](art/rules.webp)

![The servers that run something other than their egg says](art/others.webp)

### In your language, on your phone

<img src="art/arabic.webp" width="32%" alt="The blocks in Arabic on a phone, the command itself from left to right">

## Install

In the panel: take the `.pteroext` file from the newest release, open Admin, Extensions, press Install, choose it and tick "Enable after install".

Or with [blx](https://github.com/bloxent/bloxent):

    blx install startup

You need Pterodactyl v2. The scheduler of the panel has to run, as the panel itself needs it.

Then open a server and there "Start command".

After installing, only administrators change something, as in the panel itself. Everybody else with the right `startup.read` sees the blocks, what is checked and
what differs from the egg. To let people change the command of their servers, open Admin, Start command, Rules and switch on "People may change the command",
for all eggs or for one. Then whoever has `startup.update` may change, add and take out blocks, use sets, try changes out and go back.

The panel takes the word in its menu from the package, so that one stays English unless the extension
[Languages](https://github.com/bloxent/languages) is installed.

## When it is switched off or removed

| | The commands | A trial that is running | Variables of your own |
|---|---|---|---|
| Switched off | stay as they are and work | ends, what worked before is back | stay in the command; the program does not get them until it is on again |
| Removed, "Servers keep their commands" | stay as they are and work | ends, what worked before is back | their values stay in the command, the rest is deleted |
| Removed, "Servers get the egg's command back" | the egg's own, where Startup had changed it | ends, what worked before is back | deleted |

You choose between the last two under Admin, Start command, Settings, before you remove it (`blx remove startup`, or the page Extensions). The first is what
counts if you choose nothing. A command somebody wrote by hand is never touched. Sets, rules and the record are deleted.

## With our other extensions

Startup works alone. If one of these is there, it uses it:

| Extension | What it adds |
|---|---|
| Plans | for which servers it is open, whether there is a trial start and how many variables |
| Hooks | changed, back to the egg, a trial began, was good or went back |
| Planner | the end of a trial stands in the calendar |
| Zrzur Bot | messages arrive in Zrzur; without it by e-mail |

What Palworld and Factorio put before the command of a server is shown as theirs. It stays in front whatever you change, also with "back to the egg". If that
extension is gone and its piece is still there, an administrator can take it out.

It waits while another of our extensions works on the same server, and they wait for a trial.

## What is safe about it

- Nobody writes into the command freely. The page sends blocks, and the panel takes only those it knows, with a value of the right kind. Quotes, `;`, `$( )`,
  line breaks and everything else that means something to a shell are refused, also from administrators.
- What the egg does with the shell stays as it is and cannot be changed or doubled.
- What the egg hides stays hidden, here too, and cannot be put anywhere else in the command. Only variables whose rules let nothing in but one plain word can
  be added.
- Names that change how a shell, Java, Node or Python itself works cannot be used for variables of your own.
- It starts closed: nobody but an administrator changes a command before you open it.
- The panel's own rights count: `startup.read` to look, `startup.update` to change, `startup.docker-image` for the image, the rights over power for a trial,
  the one over the console for its log. Nothing happens on suspended servers or while one is installed or moved.
- The command goes through the panel's own action, so the node (Wings) gets it as always.
- Two people at once: the second one is told, and their change is laid on top of the new command to look at again.

## Limits

- The line "Bloxent by Zrzur" has to stay. Where it is removed, the extension stops until it is back; the panel goes on. A trial that runs at that moment waits
  until then.
- A program can read all variables it is started with, so also the secret ones, and whoever may see its files or console may find them there.
- After a trial that failed, a server that ran before is started again about a minute later. So long it can take until the panel hears of a Stop on the
  console, and a server somebody stopped is not started again. If the node is set to tell such things less often than once a minute, a Stop can be missed.
- The game counts as up when the node says so. For some eggs that is as soon as the program runs.
- Commands of a shape we do not know are shown and compared, and not taken apart.
- What is said about flags was tried with Java 11, 17, 21 and 25. For other versions less is said.
- Java before 15 may not see the memory limit of a server on a Linux of today. There the sets write a fixed size instead of a percentage, so it does not
  grow by itself when the server gets more memory.
- An image that starts a program of its own and does not read the start command cannot be tried out: it runs, whatever the command says.

## What was tried, and what not

On a real panel with MariaDB and a real node: trials with a real Paper server (1.21.8) and small programs that came up, that ended at once, that were stopped by
hand, killed or suspended meanwhile, with the node away for a while, and with an update of this extension in the middle, all with nobody at the page. Every set
on Java 11, 17, 21 and 25, and with Paper on Java 21 and 25. Two people at the same moment, 20 times. More than thirty ways to smuggle something into the command.

Not tried: other game servers than Paper (their commands are only taken apart, checked and changed), other Java distributions than the one in the panel's
images, real letters and messages in Zrzur, Safari, Firefox and a real phone.

## Outside calls

None. No tracking.
