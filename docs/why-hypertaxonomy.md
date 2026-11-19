---
title: Why HyperTaxonomy
nav_order: 2
---

# Why HyperTaxonomy

WordPress organizes content with taxonomies, and offers two kinds: flat ones like tags, and trees like categories. Both make you choose where a term belongs, and both lose content when a term belongs in more than one place. This page shows the problem with one example, how HyperTaxonomy solves it, and how the result can be queried.

## Tags have no structure

Tags don't know about each other. A post tagged *Dog* doesn't appear in the *Canines* archive, even though every dog is a canine. To get it there, every dog post has to be tagged *Canines* too, by hand, and every editor has to remember to do it. Archives drift out of step with each other as soon as someone forgets.

## A tree answers one question

A category tree fixes that for one structure. Sort animals by descent, and *Dog* sits under *Canines*, under *Mammals*: a post filed under *Dog* appears in all three archives. The tree works because every level answers the same question: what is this animal descended from?

But a dog is also a service animal, a role it shares with miniature ponies. And a dog needs regular vaccinations, as cats and ferrets do. Those are different questions, *what work does it do?* and *how must it be cared for?*, and their answers don't fit the descent tree. Mixing them into it would break it: a miniature pony isn't a canine.

So each question needs its own tree. But a category has only one parent, so *Dog* can sit in only one of them. Every other tree gets its own duplicate *Dog*:

![Three category trees. By descent: Mammals has Canines (Dog, Wolf), Felines (Cat), Equines (Mini pony) and Mustelids (Ferret). By role: Service animals has a second Dog and a second Mini pony. By care: Pets requiring vaccination has a third Dog, a second Cat and a second Ferret. Every animal outside the first tree is a duplicate term.](assets/images/why-trees.svg)

The duplicates aren't connected. A post about guide dogs filed under the service-animal *Dog* never appears in the *Canines* archive, and a post filed under the descent tree's *Dog* never appears among service animals. To show a post everywhere it belongs, an editor has to file it under every copy, which is the tag problem again.

Custom taxonomies don't help. Each one is either flat or a tree, with the same limits.

## One term, many structures

HyperTaxonomy lets a term belong to as many structures as it needs, without copies. Keep the descent tree as it is. Add *Service animals* and *Pets requiring vaccination* as categories in the same taxonomy, and have each one **include** the terms that belong to it:

- *Service animals* includes *Dog* and *Mini pony*.
- *Pets requiring vaccination* includes *Dog*, *Cat* and *Ferret*.

There is still one *Dog*. Each structure is a set, and the sets overlap wherever the animals do:

![A Venn diagram of three overlapping sets: Canines (Dog, Wolf), Service animals (Dog, Mini pony) and Pets requiring vaccination (Dog, Cat, Ferret). Dog sits where all three overlap.](assets/images/why-venn.svg)

A post filed only under *Dog* now appears in the *Canines*, *Service animals* and *Pets requiring vaccination* archives. A post filed under *Cat* appears under *Felines* and *Pets requiring vaccination*. Each structure keeps its own question intact, and nobody re-tags anything.

## Beyond inclusion

Inclusion is the main tool, but HyperTaxonomy adds others for the same kind of problem:

- **Synonyms:** two terms that are set up to include each other, like *USA* and *United States*, show each other's posts in their archives.
- **Term Groups:** a named set of terms that can be included as a whole. If *Service animals* includes a *Guide animals* **group**, every animal added to the group joins the service-animal archive automatically.
- **Redirects:** a term with an alternative or outdated name sends visitors to its replacement/preferred term with a permanent HTTP redirect, keeping its search ranking and existing links functional.
- **Your own relationship types,** named relationships between concepts specific to your domain, of two kinds:
  - An **inclusion-based** type works like the built-in inclusion, but under a name of your choosing: a veterinary site could say *Rabies vaccine* ***protects*** *Dog*, and the *Rabies vaccine* archive and search results will pick up dog posts exactly as with *includes*.
  - A **custom** type only records the connection, for example *Dog* ***can live with*** *Cat*. HyperTaxonomy stores it, shows it in the term editor and returns it through its API, while your theme or plugin decides what it does, such as listing compatible pets on an animal's page.

  To create them, see [Term Relationships&nbsp;→ Custom Relationship Types](user-guide/term-relationships.html#custom-relationship-types); for the API, see the [Developer Reference](developer-reference/custom-taxonomy.html#custom-relationship-types).
- **Relevance:** HyperTaxonomy records how central each term is to each post, so search results and related posts rank a dedicated dog-training guide above a post that mentions dogs in passing.

## Querying the graph

Together, the terms and their relationships form a graph. Every archive and every search walks it: it starts from the terms you ask about, follows the relationships that pull other terms' posts in, and collects the posts of every term it reaches. Searches also follow redirects, so posts still tagged with a retired term are found under its replacement. Relationships that only record a connection, like *can live with*, stay in the graph for your theme and tools to use, but aren't followed:

![A search for Service animals follows its synonym to Assistance animals, its inclusions to Dog and Mini pony, its included group Mobility helpers to the member Capuchin monkey, and the redirect from Seeing-eye dog to Dog. It doesn't follow Dog can live with Cat, or go up from Dog to its parent Canines. The search finds posts tagged Dog, Seeing-eye dog, Mini pony, Capuchin monkey and Assistance animals, though no post is tagged Service animals.](assets/images/why-traversal.svg)

An archive page asks the simplest question: everything about one term. For anything more, HyperTaxonomy offers two ways to query the same graph, and WP-SKOS adds a third:

- **The [Search Widget](user-guide/search-widget.html)** is a query that site admins build in advance. They decide which taxonomies, terms and groups each field offers, whether a field matches any, all or none of the selected terms, which relationships it follows, and how fields combine: field groups join them with AND or OR, and nest to any depth. Visitors just pick terms from the form.
- **[PowerSearch](user-guide/powersearch.html)** works like a command line. Visitors type words and operators in one line, such as `+tag:dog -tag:cat title:training`, and every term still brings in the terms related to it. The operators combine on one level: there are no parentheses or nested groups.
- **[WP-SKOS](https://hypertaxonomy.org/wp-skos/)** publishes the graph as linked data in the [SKOS](https://www.w3.org/2004/02/skos/) standard: every term gets a stable URI, hierarchy becomes `skos:broader` and `skos:narrower`, HyperTaxonomy's relationships become `skos:related` (with a typed sub-property saying which relationship it is), and term groups become collections. Clients can ask for the posts about any combination of concepts, browse the vocabulary through a Skosmos-compatible API, or load the whole vocabulary into a triple store and query it there, with SPARQL or AI tools, for questions no form anticipates.

## Where to next

- **[Getting started](./#getting-started)** — install the plugin and set up your first inclusion.
- **[A web of concepts](https://hypertaxonomy.org/vision.html)** — the essay behind the whole suite: why connected terms matter, within a site and across the web.
- **[Concepts](user-guide/concepts.html)** — every relationship type, and which to use when.
- **[Modeling Guide](user-guide/modeling-guide.html)** — patterns for structuring real content.
