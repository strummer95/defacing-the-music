<?php
// Episode scripts for the teleprompter. Stored in data/scripts.json (flock-locked, never overwritten by a pull).
require_once __DIR__ . '/auth.php';

// Scripts that ship with the site (lib/seed/*.txt). Each is added once: if it was already added
// (even if Duck deleted or edited it since) or a script with that episode number exists, it's skipped.
const DTM_SEEDS = [
  'episode-00' => ['0', 'Due To Unforeseen Circumstances', 'Who Gave This Guy a Mic?'],
  'episode-01' => ['1', 'Due To Excessive Flash Powder', 'Who Gave The Who Explosives?'],
  'episode-02' => ['2', 'Due To Not Giving Peace a Chance', 'Who Asked Fred Durst to Be a Therapist?'],
  'episode-03' => ['3', 'Due To a Possible Rabies Infection', 'Who Let That Guy Bring a Bat?'],
  // Library scripts: no episode number until Duck makes them an episode.
  'story-disco-demolition'      => ['', 'Due To Excessive Disco', 'Who Let a DJ Blow Up Center Field?'],
  'story-disco-demolition-story' => ['', 'Due To Excessive Disco (story version)', 'Who Let a DJ Blow Up Center Field?'], // Duck, Dec 5: told as a read-through story
  'story-dmb-bus'               => ['', 'Due To a Septic Tank Over the River', 'Who Let the Bus Driver Find the Bridge?'],
  'story-fyre-festival'         => ['', 'Due To a Cheese Sandwich', 'Who Sold Them Paradise?'],
  'story-milli-vanilli'         => ['', 'Due To a Skipping Track', 'Who Let the Tape Run?'],
  'story-sex-pistols-grundy'    => ['', 'Due To Language', 'Who Dared the Sex Pistols?'],
  'story-jerry-lee-graceland'   => ['', 'Due To Great Balls of Firearms', 'Who Let Jerry Lee Back to Graceland?'],
  'story-jerry-lee-graceland-bullets' => ['', 'Due To Great Balls of Firearms (bullet version)', 'Who Let Jerry Lee Back to Graceland?'], // Duck, Dec 3: talking points, the full script stays
  'story-montreux-fire'         => ['', 'Due To a Flare Gun Indoors', 'Who Brought a Flare Gun to a Zappa Show?'],
  'story-metallica-gnr-montreal'=> ['', 'Due To Pyro and a Sore Throat', 'Who Stood James Hetfield on the Flamethrower?'],
  'story-gg-allin'              => ['', 'Due To Everything', 'Who Kept Booking GG Allin?'],
  // Main-episode ideas Duck asked for (Nov 24): land in Episodes as ideas, not scripts yet.
  'story-mj-beatles-catalog'    => ['', 'Due To a Hot Business Tip', 'Who Taught Michael Jackson About Publishing?'],
  'story-rammstein'             => ['', 'Due To Excessive Pyrotechnics', 'Why Did Rammstein Go To Jail In Massachusetts?'],
  'story-napster'               => ['', 'Due To Unauthorized Downloading', 'Who Brought Lars Ulrich the Boxes?'],
  'story-studio-54'             => ['', 'Due To a Strict Door Policy', 'Who Kept Chic Out of Studio 54?'],
  'story-studio-54-story' => ['', 'Due To a Strict Door Policy (story version)', 'Who Kept Chic Out of Studio 54?'], // Duck, Dec 5: told as a read-through story
  // Duck, Nov 30: "draft up both those episodes" (land as Drafts)
  'story-klf-burn'              => ['', 'Due To a Small Fire', 'Who Gave the KLF a Million Pounds?'],
  'story-27-club'               => ['', 'Due To a Statistical Anomaly', 'Who Started the 27 Club?'],
  'story-icp-gathering'         => ['', 'Due To an Excessive Gathering of Clowns', 'Who Let ICP Host a Festival?'], // Duck, Dec 1
  // Off The Record ideas Duck picked (Nov 23): land in Side Stories as ideas, not scripts yet.
  'otr-brown-mms' => ['', "B-Side: Van Halen's Brown M&M's", "Did Van Halen really ban brown M&M's?"],
  'otr-hendrix-parakeets' => ['', "B-Side: Hendrix and London's Parakeets", "Did Jimi Hendrix let loose London's wild parrots?"],
  'otr-dark-side-rainbow' => ['', "B-Side: Dark Side of the Rainbow", "Did Pink Floyd secretly score The Wizard of Oz?"],
  'otr-kiss-blood-comic' => ['', "B-Side: KISS Bled Into a Comic Book", "Did KISS really print their blood in a comic?"],
  'otr-phil-collins-drowning' => ['', "B-Side: In the Air Tonight", "Did Phil Collins watch a man drown?"],
  'otr-gene-simmons-tongue' => ['', "B-Side: Gene Simmons's Cow Tongue", "Did Gene Simmons get a cow's tongue grafted on?"],
  'otr-ozzy-ants' => ['', "B-Side: Ozzy and the Ants", "Did Ozzy really snort a line of ants?"],
  'otr-dave-matthews-bus' => ['', "B-Side: The Dave Matthews Band Bus", "Did the Dave Matthews Band really dump on a tour boat?"], // Duck, Nov 28: keep it in both places, B-Side story and full-episode draft
  // Themed B-Side stories (Duck, Nov 28): Tour Disasters and Riders.
  'otr-sabbath-stonehenge' => ['', "B-Side: Black Sabbath's Stonehenge", "Did Spinal Tap steal Sabbath's Stonehenge?"],
  'otr-hendrix-monkees' => ['', "B-Side: Hendrix Opens for the Monkees", "Did Hendrix get kicked off the Monkees tour for being too dirty?"],
  'otr-fake-fleetwood-mac' => ['', "B-Side: The Fake Fleetwood Mac", "Did a fake Fleetwood Mac really tour America?"],
  'otr-iggy-rider' => ['', "B-Side: Iggy Pop's Rider", "Does Iggy Pop have the craziest rider in rock?"],
  'otr-foo-fighters-rider' => ['', "B-Side: The Foo Fighters' Coloring Book", "Are crazy riders just rock stars being divas?"],
  // Press Junkets From Hell (Duck, Dec 9).
  'otr-brinsley-schwarz-hype' => ['', "B-Side: The Brinsley Schwarz Hype", "Can you fly the whole press to New York and buy a hit?"],
  'otr-rihanna-777' => ['', "B-Side: Rihanna's 777 Tour", "What happens when 150 journalists get no quotes?"],
  'otr-louie-louie-fbi' => ['', "B-Side: Louie Louie vs. the FBI", "Are there dirty words hidden in Louie Louie?"],
  // Full Off The Record episodes (Duck, Nov 23: 3 quick, direct stories per episode).
  'otr-vol-1' => ['', "B-Side: Candy, Blood and a Cow Tongue", "Brown M&M's, the KISS blood comic, Gene's tongue"],
  'otr-vol-2' => ['', "B-Side: Oz, Phil and the Parakeets", "Dark Side of the Rainbow, In the Air Tonight, Hendrix's parakeets"],
  'otr-ashlee-simpson-snl' => ['', "B-Side: Ashlee Simpson's Hoedown", "Was Ashlee Simpson really lip-syncing on SNL?"],
  'otr-madonna-cape' => ['', "B-Side: Madonna's Cape", "Did Madonna's own cape pull her down the stairs?"],
  'otr-janet-super-bowl' => ['', "B-Side: The Wardrobe Malfunction", "Did the Super Bowl halftime show really help create YouTube?"],
  'otr-live-tv-disasters' => ['', "B-Side: Live TV Disasters", "Ashlee Simpson's hoedown, Madonna's cape, Janet Jackson's halftime show"], // Duck, Dec 1
  'otr-backstage-demands' => ['', "B-Side: Backstage Demands", "Van Halen's brown M&M's, Iggy Pop's rider, the Foo Fighters' coloring book"], // Duck, Nov 29: recording tonight
  'otr-tour-disasters' => ['', "B-Side: Tour Disasters", "Sabbath's Stonehenge, Hendrix opening for the Monkees, the fake Fleetwood Mac, the Dave Matthews Band bus"], // Duck, Dec 20: "prepare tour disasters and standins also"
  'otr-stand-ins' => ['', "B-Side: Stand-Ins", "A fan drums for the Who, Ripper Owens joins Judas Priest, Metallica without Lars, Journey finds Arnel Pineda"], // Duck, Dec 20
  // Fresh Tracks Duck picked (Nov 23): one story per solo video.
  'ft-stubhub-phantom-concert' => ['', "Fresh Tracks: StubHub's Phantom Concert", ''],
  'ft-slayer-forum-seats' => ['', "Fresh Tracks: Slayer Fans vs. the Seats", ''],
  'ft-ye-band-room-opera' => ['', "Fresh Tracks: Kanye's Band Room Opera", ''],
  'ft-gta-songs-expire' => ['', "Fresh Tracks: GTA's Songs Have an Expiration Date", ''],
  'ft-gta6-content-id' => ['', "Fresh Tracks: The Guy Who Claimed GTA 6", ''],
  'ft-gta6-number-one' => ['', "Fresh Tracks: 57,000 Bought a Video Game Soundtrack on Vinyl", ''],
  'ft-goo-goo-dolls-halftime' => ['', "Fresh Tracks: The Goo Goo Dolls' One-Minute Halftime Show", ''],
  'ft-coachella-walmart' => ['', "Fresh Tracks: Coachella Sues Walmart", ''],
  'ft-youtube-warner' => ['', "Fresh Tracks: YouTube's Billion-Dollar Label Year", ''],
  'ft-ozzy-bathead-bourbon' => ['', "Fresh Tracks: Ozzy's Bat Bourbon", '', '031fa74a3d1576c3664d10d08cdfe1444ae0193c', 'c6838f6ccae38cc49399e4a4a7c40ccf671eef2e'], // Duck, Dec 1
  'ft-kiss-macys-parade' => ['', "Fresh Tracks: KISS Got a U-Haul", ''],
];

// sha1 of earlier shipped versions of each seed. If a script on the server still matches one of these
// exactly (Duck never edited it), it gets upgraded to the current seed text. Edited scripts are never touched.
const DTM_SEED_OLD = [
  'ft-ozzy-bathead-bourbon' => ['d42ce0b49f8a0f1b31ba25ade12932a36b0962b8', '498e4602a19b9cf613444e99a48989b4b3c91863', 'f39be20ec5e1323d74defe5c624107bac36c54c1'],
  'ft-gta6-content-id' => ['7839d81d9983a48091173a17128d082ec6f8a150', 'de4f98538aae9ebc2d537eed71c5fad93661806a', '0f5ded23a47d1783ceb2a24f56b958bca4fabda2', '7fb8943abcd43173637eb5b7a0f572a70939503c'],
  'ft-gta-songs-expire' => ['8e847eaad29de18e75bf0b4068d0e1f8e4931229', '99556005b2fe693ae08195910d5550e6edfce321', '0cce8fe6562340c3e29f83d54a07c8641b9db5fa'],
  'ft-ye-band-room-opera' => ['a900870fe3f750e324f26a171827f3e8bbc300f1', 'cc81fb8c5e2763887c8c33753b750e9922e5c87f'],
  'ft-slayer-forum-seats' => ['c5a28081020bbaf30f833c1ca7b9026cee91c214'],
  'ft-stubhub-phantom-concert' => ['4ee55457557182573c0499930b09c84dedcb7b72', 'a9380164ee244d72143a4857964b6d2e2d03e4af', '1eb8cd6ce4edd8ca2b3f0bc25ad464628fde7d1f'], // first tellings (confusing about who booked what)
  'otr-vol-2' => ['2e91936294f739961f0d347b1b473da6a191453e', 'dcf04ce632b09e731f73ef8fd4b706f66f961f1f'],
  'otr-vol-1' => ['5012ee992e62ef8001038379a1d3e7ce5dbc4f2a', '60c80a50c400b2ddda0d3c6195100d02ca979eee', '906f3694ad92bb01f17990124683d25426e24c4b'],
  'otr-brown-mms' => ['46bf539450138b0e68278f9993675900462f9546', '97741a8f637102e9c7a91840eb8308d56ff62677', '185337d55dab189a8e3351952deeba8fa15b715e', '7c53e50f38892aee16ab298b2935549f48310d88', '293164052aa0904ef3c7e378fbb04a4b1f282782'], // the idea notes, before they became story blocks
  'otr-hendrix-parakeets' => ['06f3370707c1c2758c3302e29563441752ac8974', '179fa24af4c8ad5bb6df5792a7ed1108bdefd701', '4f51898280fb4216104bf3a9f40581c936dfdef5', '35bff234bc72ee501038171841a125f85a7f2a42'], // the idea notes, before they became story blocks
  'otr-dark-side-rainbow' => ['fa5f87d7f01170923c907b0f0a75207e7e907a01', '5cbf2cb1f807430625cbeed760013f1f3f9f19ec', '000d21b5e05b99b4afc716ca3f35542500f67c99', '89b52b1d284c97223c41a9244be8d8d0b32ec2db'], // the idea notes, before they became story blocks
  'otr-kiss-blood-comic' => ['519ea0ac316cf99a1fb04b71622899b73323089d', '72da21a3c7a9480df661c93841d39bab8ada4573', 'c6352cf22ed899c1c36492e2ca259f95dbe2a141', 'c5f4be9822d51d9e8467e101809a175225e6e633'], // the idea notes, before they became story blocks
  'otr-phil-collins-drowning' => ['1b6c47848eb56876ce51a9ce7df3e0beec51fbee', '7ce9d8c5e2bd4454761aff53ea27dc9aa47c2424', 'c090b3d54c1bbdda9e0215cf59b3bb25dcd203a2', 'eac7f5492f3d27a8b53c77ba195df1372785933d'], // the idea notes, before they became story blocks
  'otr-gene-simmons-tongue' => ['d920ccadfb047027d609be7e35a3fd2b1a4014fc', '8cea70436b48d93571c7ac4665d16bec663f2783', '147e9f8f20d074fb17d6a85fdec2f415497894e4', '4574626fde840d79f37e13cf6acd6e1a04145c38'], // the idea notes, before they became story blocks
  'otr-ozzy-ants' => ['2bde68aa0a45ec634f7b974032651d44364a8823', 'd2805e55a366f14af5a095dcd406be4c12c04696', '94d6b549bb99e8be4e3ec3d9fa594495aa0efc56', '896b46a5503ed26fbd04f98a09125510b0423c37'], // the idea notes, before they became story blocks
  'episode-00' => ['0a3c62561acfefa9b47142542b2566c6c40aaa2a', '7232a021773d9aa2a230518fa393f16447343a59', 'd61ecbce297a5442a2a42112b2a583f61d133e1b', '9fb19500807901e9cf1d32c3ebff9918e42ad46c', 'e40daceeba30539686c8fbe484a7c645b2e688fb'],
  'episode-01' => ['0ad617e1ddbffcc280e0a6c9760e8268d0fe2717', '7b3dbd18cefdbf8b0f5b173c5b673be91be4aeee', '305bfaa521a7e92ea540da27d1e71e68b29afc18', '4c534b033ad2e436832c01d045a51a5a74f49e1f', '6b7e320eed0fe6ac0402a18be46009af1e8e1442', 'fa7f326e9b310ee92d5a88bb9c4772ea4ac5d313', '0c7dc51dce8b66aad0ddd26579234aa52e38ccd7', '91ea8b21657d392a16d1ab471d2625abacba505c', '2f5511ac3b078a4619f203d1928f2c566149ebbd', 'adfd9d5a2a7b8580ef155ee7a85e6bdd525eab67', '7cdc28b44f7ecdb07e533a805b79d065c95ccb0a', '1920d492ec9c21b683fa9613016122568ee0c3bf'],
  'episode-02' => ['9699dcc012bd232b28aec8f657c1482d538d61f5', '687fbe72cc2458ddad679552cf3aa2290c9f9e48', 'b76c280a63359aa13c883bc417f09f6adddab2c5', '6cd32e7d91cb8997871fa61fe41049777ec0633b', '753f5b89fd82ccc4eabdfa52a5f06e4ff26b92f9', '3ac5d60d055afac5ed18ffb2f767e0875e240f08', '8959ceeb759ab1b8783254ff339726735f07546d', '7a89853673f1480bc1808326f4e584396607f523', '2e7ac65438c3d6c86fe5fb8ae2ade3cc1c87ce4c', '447f1afc31457162070dbda3cbf53a9e5479bb99', 'b2d5e48ee734a3100bfefdb58bba16c605d14971', '940d2899c4cfbf8e05619caf278fc63e7349e041', '1a1cc66ea5721695bd21f501d3bb17d97dfb4f59', '5b0961c8bef94983a55600990b7b1b6c0b253556', '85319a50de877ee834acd790034855c3afefe3bf', '742e4da6dd6c55d1ea3dab3ca99e3764c8b4852b', '0c5f40fefe115df3c103a98dbe2eaa2d74119e43', 'a572618a70a64e6939410843e521578e0a894262', '6d3373d80a0a4ec97dba3167e3831184de2a0dfe', '451a3835f1044e8dc955dcdeffa5d73650319413', '0e4d652801e5a192271900d0594abd3d8df6bc55', '202c95ab6b5c6633a9e9044290b918f27f8f84f4'],
  'episode-03' => ['a95c81044af6ccae27de7c120ab6ccbf6f91c375', 'c4f5e7c8a43992869c40ad4fae986b8143646781', 'c02bf5dcf4b3383c30fad282fe5470e99eec82f1', '49c09096b60f68d41f99caf79d6547a3d0d968c2', '5d356b15f96b61936f8fda8b601284b2f4dafc4e', '14e7d40dc153a8f1521d67111baebb1d61af5b53', '8b5f17270f933b7cf89deaa61943ff90fe1bf8ef', '2f2852fde320f56711139f4bc1829026736f6d74', 'ebfe75b0f7632178d048e303a4ee16b802eef276', '13aae67f970a3671b0e0ca56850d8dd953f53d95', '79daf04ce6eda2b843d49dbcefd387efe4ccf523', 'e234d0aae612747824b57da95529b19bf6b70743', 'e910aa0f16b0c5be0a412c6ae78f5843013dc0f2', '8a33fb9ec3d6733dd1adea71bb825c607f76f3c7', 'fd596e0a5457f75e4a9e6e472d452e3d4c560c83', 'c0e47664159b27ce034606e02cc452fd1e48c0ae', '06f3d5c670b7b74c4a4a9f2876a40cfb1821553d', '619b12521f2f70bda5d2b3dc3555147dd7c7bd9a', 'a2ff0ad3aabf3541e0783d036ce399dd6f7cd138'],
  'story-disco-demolition' => ['0804b0c9682b79aaf9f7716bab6dfb114c3ae0e8', '729fae1af1b9f6c002f0fa941b70633784660f2d', 'e982882cd6f38b653862f6af2ec02d40b924c16d', '4d2027e67c2217fe71be9535c09c3c08d3e89f80', '70f8d0a76bf402fe83f3a1bed8bf44eb304ae7d8', '92dcaec97507f05e2b60519cca40416ecb7754c0', 'a5b697ea2511b5e3a9f983892e3ca2f544c8dd9b', 'f79782385ab397529c03ab85fc555df0d3a3ada1', '23efa643d8897dc451879aedf55a2bd61d7ffefd', 'c1337a5b7fcdb8d236d8378a8846c823c257d33f', '3b4f4b1ff968611314ac9f9c527de406a40d6833', '69029ed95b7ad71dee91c9a7a676bd843eb17b9d', 'f285af85e63f23ab128507285db266039b002c33', 'd600ce9fe206f20e6e8e7684cfe855f4ac540206', 'e321f19fa3152a53bb04df6dffec4f4842866b38'],
  'story-dmb-bus' => ['b688ec518f0b47630373d1373f73ec663a3fa1b1', '95b8bed82284c7992a91680dcf1bf22d935e3f79', '0772952fa1b1ea245a6f60c6cf36eec9a92110ce', 'cf8600e2cffa7d404e995fffc47a189d2bd5e7e3', 'c4a2183f56aa6d0b0db2a01a084fdf8de2363ea8', '7258a48e5121338d3c86fb7ffeabeaeca05fced2', '57c2ab10ad12c55b56401c63d451ae258eba9c66'],
  'story-fyre-festival' => ['d75c5097a7aedb7786f171f9ca04065bfc6eed89', 'ac7c484afa666ba42f140cd16141148af893ab6b', '2a104530ee95bc40c824b8fa646b6d07fd332ce6', 'd6d84255abf2bdd50c7419c2e7681c05d5cd4f12', '2adb1165cbd085e79ab9b68439466f342cfafd24', 'd38c4d727776020cccfe682ead2417fe2dbbf362', '853ad6c0697c984ea19564ef56820958c8a8e65f', '1e08c0b30eb12bbc9e03b146d77f2d23b1f21515', '25736a94d928144fd969c0bfad3cf437af8095ba'],
  'story-gg-allin' => ['4c037d575f180c786c9ba74e76abd5b7a9cf82ff', '08d68fc6e643fa0a31d7204e9853d0e31a1daa14', 'c6d78629c027f7367de686490b60db2c3ba8622c', '90265d8390cf7486ab2454cfafec27842d547765', 'dae2b46ffaaf361f62adedeafa027e47d7066d75', 'f8248e9d86d5406a13cb3efca5127e7ca8ec602a', '7dcc920002b2cacb2fd09f8c9e2f42767a306af4'],
  'story-jerry-lee-graceland' => ['b5dd54bfe182db306d128eafb9615fa76e03c8fc', 'c529afbd373824cb730f0ad76505b7cd6851bf9a', 'c882b610870cd66067ab08db6e193e8f3b2a4bc0', 'ecad2fd6ef45f1e1192b76897e08f72104d8154a', '1b2c151a998f05b7e7efbbfbee64bf7c1b659415', 'f6de35ccd95827299cbbcee7387c994cadb9bb50', '67d141233f8c3c81a206ed40f2bcd2c8296b0b27', 'c71b36299acfa31be85fc2ecfc791e2006a08da2', 'e3a526074e76bcb15121512c3e1b0a5d82d4cc0f', '4c3f31da400aa96e8730c535268d15ff88f672f0', '53a5c8da8df0cfbadf759d4ac16ace82fa555f82', 'f1ed7b825429757ea431360ccb5cb6a1d4171250', '12b1272cdee5c8356b139e005e171dd17cd23def', '30cf2719817ae9f89687df5eddd1e4ae26a19755', '96938adc2dbf4d482e671b2a9fcc4e9b9819b404', '44d295c9d4f5907b81d9b7c6bde97aa764144c92', '060d83489b4f15474bc18e9ddf8a49cff78df46d', '71cf951ffe7e42c572049a4c3ded5270321d1b3c', 'fdf244593d14884a00b6c8e0cc3d2ece6548d020', 'c942f9b299078172ebcc9176c05b4bdeb5c1afdb', '7ff278a88736fd61ae875cbec633e7f0acbe64ed', 'cf5c1d78873a4863462ed38ee056e16dbd5f5097', '5724e45d5d6690bd6d6c29a5e042a0c9c7168130', 'c4e9480da47b22ea2cea5d89d02b6ac94fe5e8d3', '13d9873061697c80cad8d5ae9291b4162a6c9be8', '09c47e11ffc48d8da3ca7acdb4d97cd73c30f09e', 'efd6159847f0d8d81e07fc84f7618e1ccd8c8862', 'b7b7a459dc1b7ca7d9572d9a0f61a04fa935a588', '15c81d948f52007d8eaae2aa88c1e5e27ea50b9e', '66ffe1085897b1e0ab257744528164ef988e6d0d', 'c1cac52a97b7fd96c64d1227c1b305484e5b3667', 'c0df18fd05855b45f71ee96630d0dc4608a92732', 'ff807aed0f0110fb0c65c3c6d70f4cb9e81fc4af', 'e1ed9f729a59d2c467571fec8515e074016c2ba7'],
  'story-metallica-gnr-montreal' => ['3ca77605ef5cc95a6b854130d6efa2422797e165', 'a7dad0ed695be61f20b2973d8288e7ec8c86cf48', '618a52da21fb82d6f1880b2443a24b90466e65ed', 'df2bf8d04a5effe13d6528ac68fcb6aef09dd107', '92a90ea060a22dcd0805efd7d0303bbbf64a75a7', 'd1756a056445e2250452f5486af696805bc4db18', '1a47e0c7ca5e9d3df650126754f86fdda55d153b'],
  'story-milli-vanilli' => ['40e13115fb21719ba6100eca5ee905ff4ba62384', '3c2e6640338309ad8ba074c89d160eb2bf08144b', '80426cefcd98d892351591172fdacd4a23d26a78', '3456c1323858db2d7e76d640f2bad87b30e4b92e', '68c61451cda82ebddbfa744dda4dbd26099b1ff9', '54ae6761a8a6b1f5425238a673b18c095646538a'],
  'story-montreux-fire' => ['3ecd7d9bb90b0af422de2124a6d5ca2cc49b850d', 'c62fdfe5d6ed1657c193119b181fce1da736c60e', '5795a5ca24f88ae52027cb4cb2579ca6ebf50faa', '78f9ce091756b4cc9e7696706ca53b389d320439', '71bf05cb3d1b659c0261af7e7ed05642421432bd', 'ff58b6e50727ed12ec11b233df789e6c0c4cc65b', 'df4d853d7c4bfbdcb753e833e58fafe789334ccc', 'b50abd046b73246f2e2862d69558508786e40e80'],
  'story-sex-pistols-grundy' => ['6b05c0ad3511e5f9901dbdfc35bc7cdea9082a7b', '59f6cbf0d89ca110853ff09a843bae56945f9d3e', '7993347285dfc4560bee02198181b5a242952274', '8d5defe843f17f645d9ef7e49a652b35c6582bcf', '5c6d0405e697bec71b572fea4fe84841040e7359', '4ac95372d99247241afe763c480549b65d1dbd9b'],
  'story-studio-54' => ['3743d4ca836c7be6bc3cefc0a928ea5037b23adf', 'eb351fdd9f5f701f5b0c11660fd7f7b1fa47b2f6', '6d65f5374112ea1b0542c3cccedc2600122662a5', 'c10cdfed539400826157feac7da51d1b0b43f904', '4803a39822aacfb715491e3e1d5a3282c6d15044', '5e6559785790027767125fd76162a183292b8bad'],
  'ft-kiss-macys-parade' => ['570c1c5be8cd6aa516c9822b5041e3d31c40b48c', 'edf83d12c2dc4b36df8c1f1a52016fe5f423b9ca', 'd49e86e1b8aae122fa24382b81edfa8e9bb8788a'],
  'story-mj-beatles-catalog' => ['a75288e127776e839c4512fea03c01d26533513e', '158fd5b8531e05ce099c3c18584376ecc8646c65', '0c7549b00a831a453ec98a82cac03da6070f80d1', 'f1804162055faba72671989d2194e6744669e124'],
  'story-rammstein' => ['d92c31fb3e853cf3bd975741e3f1de261f1b4c76'],
  'story-napster' => ['3990efce7bcdbbabd4ff6b3277314e45c18f5759', '00e946d3ddfb802fcde1a1131e824d8a83341529'],
  'story-icp-gathering' => ['74894bf9bbf5a699e1b2228abb6b05a44d3a8ee6', '07e51ebe8488cffd87024da77b80eade15a73f54', '4bd6c6d307d53b23e1ddf6e62266bcd9dccb09c2', '31b3871724f3192f58ac58b442e8b538daf0e2d9', 'd38049417f4876f66adaf58a869f68604096bc14', '00ce16e6ea4b2a2d8a764ef9afb105df9271b58d', '88b278cf53c79589c648504b4d92b339e603a31f', 'e960a6834a98c1f022a29e1c556fe62d34a3d40b', '73310bb0e54642039cef221239dc1c63724977a0', 'ed3086aa863609f9b001d2d44dfeeda826defa2c', '4531f0971e8f07a4b4697d856f4c291a15faf043', '50644590e5be6f1da1ced6fe9d0e3c1cc08e1312', '38f73f81b6978a71af8d68c528b48864d9671650', 'f24dd84cc078570e9dc22593b08a89ba8e5b5ae8', '542df9c70e01cf6de435e9842ab3f7ddacaf5b96', '11f38e1393a82f436d2a1d7dac444f421f5e1db9', '2a695e8f822bedbf806186a5650141679f1ff51a', '56fec58255b44bf0427287c507c175667e7ed446', '5dfe1c63e5bd86f0e560c03193ee2e99d8a3b51c', '677aec2cc97a4de831832a58d9b596a05eff9736', 'fff9aeae44bb5f4a6edeac5f7ff565c5a55e3e7c', '17537730be381b65299b1eae564d226ddde8e91a', '62cecd60fcb90fd6fd8c83230ede43ad7ea6874b', 'd0739d17869c68fda9da37bf642162a0da2ada57', '2d61ecbea849d384e50f602fb433e476f1d32ef8', '3541d6ce666a64bb43739a40ba72d9a49987d1a5', '0fc4ba4e1267a69516feadb512c4a804429dce57', '80d50ac04fc7d4a9f84303c0968d27f40e798f2c', 'a5af2f3225393fb7307f8d0b6daa3393b3275039'],
  'otr-dave-matthews-bus' => ['3da6bb8383e8f0eeb8d671a4a63ba361d1b5e4c5'],
  'otr-fake-fleetwood-mac' => ['be1f1d34db6ade15928d6e786e09c6f77ebe393f'],
  'otr-foo-fighters-rider' => ['56119cb05d65213dd460de05989a5ecb2edfc897'],
  'otr-hendrix-monkees' => ['b4afcf2eaf9a272f9a31d3ed77e7574d75a955b1'],
  'otr-iggy-rider' => ['a86e479f0729790d4298701e2273326422576715'],
  'otr-sabbath-stonehenge' => ['96689764ead84cb875c8fce4eb7e85b35eb06f59'],
  'story-27-club' => ['eaf1e86db73b4224e8f12af373867dfc0e89b571', 'c8f1dab171f9ac88b2e96e04f8d516e79e9a7d3e', 'b2db641cc7bbd44ff51e4409dd8e9c4fa5991ba8', '5fc139fff7b4f6870c424dc94f3d51ce58d46188', '971240550a10a4bc9e8086b87b73628bb8178222', '1f55465f478be52db0955da50988cdb3f9eeeb68'],
  'ft-goo-goo-dolls-halftime' => ['860591565ae6e61e4101dd0603c2297b1223a9ec'],
];

// Seeds that aren't main-show scripts: their type and starting status (everything else: main episode, Ready).
const DTM_SEED_KINDS = [
  'otr-brown-mms' => 'otr', 'otr-hendrix-parakeets' => 'otr', 'otr-dark-side-rainbow' => 'otr', 'otr-kiss-blood-comic' => 'otr',
  'otr-phil-collins-drowning' => 'otr', 'otr-gene-simmons-tongue' => 'otr', 'otr-ozzy-ants' => 'otr', 'otr-dave-matthews-bus' => 'otr', 'otr-sabbath-stonehenge' => 'otr', 'otr-hendrix-monkees' => 'otr', 'otr-fake-fleetwood-mac' => 'otr', 'otr-iggy-rider' => 'otr', 'otr-foo-fighters-rider' => 'otr', 'otr-brinsley-schwarz-hype' => 'otr', 'otr-rihanna-777' => 'otr', 'otr-louie-louie-fbi' => 'otr',
  'otr-vol-1' => 'otr', 'otr-vol-2' => 'otr', 'otr-backstage-demands' => 'otr', 'otr-ashlee-simpson-snl' => 'otr', 'otr-madonna-cape' => 'otr', 'otr-janet-super-bowl' => 'otr', 'otr-live-tv-disasters' => 'otr', 'otr-tour-disasters' => 'otr', 'otr-stand-ins' => 'otr',
  'ft-stubhub-phantom-concert' => 'week', 'ft-slayer-forum-seats' => 'week', 'ft-ye-band-room-opera' => 'week', 'ft-gta-songs-expire' => 'week', 'ft-gta6-content-id' => 'week', 'ft-kiss-macys-parade' => 'week', 'ft-ozzy-bathead-bourbon' => 'week', 'ft-youtube-warner' => 'week', 'ft-coachella-walmart' => 'week', 'ft-goo-goo-dolls-halftime' => 'week', 'ft-gta6-number-one' => 'week',
];
// side-story seeds that arrive as finished scripts, not ideas
// Main-episode seeds that start as ideas (notes, not scripts).
const DTM_SEED_IDEA = []; // Nov 27: MJ, Rammstein, Napster, Studio 54 and ICP became full scripts
const DTM_SEED_READY = ['ft-ozzy-bathead-bourbon', 'otr-tour-disasters', 'otr-stand-ins', 'otr-live-tv-disasters', 'otr-ashlee-simpson-snl', 'otr-madonna-cape', 'otr-janet-super-bowl', 'otr-backstage-demands', 'otr-vol-1', 'otr-vol-2', 'otr-dave-matthews-bus', 'otr-sabbath-stonehenge', 'otr-hendrix-monkees', 'otr-fake-fleetwood-mac', 'otr-iggy-rider', 'otr-foo-fighters-rider', 'ft-gta6-content-id', 'ft-kiss-macys-parade']; // GTA 6 one is up first (Duck, Nov 24)
// Fresh Tracks picks land as drafts (Duck, Nov 23: "just put them in fresh tracks and drafts").
const DTM_SEED_DRAFT = ['otr-louie-louie-fbi', 'otr-brinsley-schwarz-hype', 'otr-rihanna-777', 'story-disco-demolition-story', 'story-studio-54-story', 'story-jerry-lee-graceland-bullets', 'ft-youtube-warner', 'ft-coachella-walmart', 'ft-goo-goo-dolls-halftime', 'ft-gta6-number-one', 'story-klf-burn', 'story-27-club', 'ft-stubhub-phantom-concert', 'ft-slayer-forum-seats', 'ft-ye-band-room-opera', 'ft-gta-songs-expire'];
const DTM_SEED_DATES = ['ft-ozzy-bathead-bourbon' => '2026-12-01', 'ft-youtube-warner' => '2026-11-23', 'ft-coachella-walmart' => '2026-11-24', 'ft-goo-goo-dolls-halftime' => '2026-11-26', 'ft-gta6-number-one' => '2026-11-29', 'ft-stubhub-phantom-concert' => '2026-11-15', 'ft-slayer-forum-seats' => '2026-11-14', 'ft-ye-band-room-opera' => '2026-11-11', 'ft-gta-songs-expire' => '2026-11-20', 'ft-gta6-content-id' => '2026-11-22', 'ft-kiss-macys-parade' => '2026-11-26']; // "happened on" for dated seeds

// Earlier shipped titles. When an unedited seed is upgraded and its title is still one of these, it gets the new one.
const DTM_SEED_OLD_TITLES = [
  'story-icp-gathering' => ['Due To Excessive Faygo'],
  'otr-brown-mms' => ['Off The Record: Van Halen\'s Brown M&M\'s'],
  'otr-hendrix-parakeets' => ['Off The Record: Hendrix and London\'s Parakeets'],
  'otr-dark-side-rainbow' => ['Off The Record: Dark Side of the Rainbow'],
  'otr-kiss-blood-comic' => ['Off The Record: KISS Bled Into a Comic Book'],
  'otr-phil-collins-drowning' => ['Off The Record: In the Air Tonight'],
  'otr-gene-simmons-tongue' => ['Off The Record: Gene Simmons\'s Cow Tongue'],
  'otr-ozzy-ants' => ['Off The Record: Ozzy and the Ants'],
  'otr-dave-matthews-bus' => ['Off The Record: The Dave Matthews Band Bus'],
  'otr-sabbath-stonehenge' => ['Off The Record: Black Sabbath\'s Stonehenge'],
  'otr-hendrix-monkees' => ['Off The Record: Hendrix Opens for the Monkees'],
  'otr-fake-fleetwood-mac' => ['Off The Record: The Fake Fleetwood Mac'],
  'otr-iggy-rider' => ['Off The Record: Iggy Pop\'s Rider'],
  'otr-foo-fighters-rider' => ['Off The Record: The Foo Fighters\' Coloring Book'],
  'otr-vol-1' => ['Off The Record: Candy, Blood and a Cow Tongue'],
  'otr-vol-2' => ['Off The Record: Oz, Phil and the Parakeets'],
  'episode-02' => ['Due To The Venue Being Ripped Apart'],
  'story-jerry-lee-graceland' => ['Due To an Unannounced Visitor'],
];

// Earlier shipped subtitles. When an unedited seed is upgraded and its subtitle is still one of these, it gets the new one.
const DTM_SEED_OLD_SUBTITLES = [
  'story-icp-gathering' => ['Who Booked Tila Tequila at the Gathering?'],
  'story-jerry-lee-graceland' => ['Who Let Jerry Lee Drive to Graceland?'],
];

// Which seed a script row came from. New rows carry 'seed'; older rows are matched by their episode number.
function dtm_row_is_seed(array $s, string $key): bool {
  if (isset($s['seed'])) return $s['seed'] === $key;
  // Rows without a seed tag are only matched by episode number for the original numbered seeds,
  // never for library seeds (number ''), so Duck's own scripts can't be mistaken for a seed.
  $n = DTM_SEEDS[$key][0];
  return $n !== '' && (string)($s['episode'] ?? '') === $n;
}

// A script still counts as unedited if only trailing whitespace changed (saving the admin form can drop the final newline).
// Dec 4 (Duck: "why do i have to update to latest after pulling latest, thats annoying"): also compare a normalized copy
// (Windows line endings, trailing spaces and blank lines ignored, since the browser form adds \r\n) against every older
// version in git (lib/seed/old-versions.json, made by tools/seed-hashes.py). So a copy Duck hasn't touched since
// Claude's last version updates by itself on Pull latest; only real edits of his are kept and need the button.
function dtm_body_norm(string $t): string {
  $t = str_replace(["\r\n", "\r"], "\n", $t);
  return implode("\n", array_filter(array_map('rtrim', explode("\n", $t)), fn($l) => trim($l) !== ''));
}
function dtm_seed_old_norm(string $key): array {
  static $all = null;
  $all ??= json_decode((string)@file_get_contents(__DIR__ . '/seed/old-versions.json'), true) ?: [];
  return $all[$key] ?? [];
}
function dtm_seed_old_all(): array { // every seed with known older versions (exact hashes, normalized ones, or both)
  $all = DTM_SEED_OLD;
  foreach (array_keys(json_decode((string)@file_get_contents(__DIR__ . '/seed/old-versions.json'), true) ?: []) as $k) $all[$k] ??= [];
  return $all;
}
function dtm_body_matches(string $body, array $old, string $key = ''): bool {
  if (in_array(sha1($body), $old, true) || in_array(sha1(rtrim($body) . "\n"), $old, true)) return true;
  return $key !== '' && in_array(sha1(dtm_body_norm($body)), dtm_seed_old_norm($key), true);
}

function dtm_upgrade_seeds(): void {
  $list = dtm_json_read('scripts.json');
  $need = false;
  foreach ($list as $s) {
    foreach (dtm_seed_old_all() as $key => $old) {
      if (dtm_row_is_seed($s, $key) && dtm_body_matches((string)$s['body'], $old, $key)) { $need = true; break 2; }
    }
  }
  if (!$need) return;
  dtm_json_update('scripts.json', function ($list) {
    foreach ($list as &$s) {
      foreach (dtm_seed_old_all() as $key => $old) {
        if (!dtm_row_is_seed($s, $key) || !dtm_body_matches((string)$s['body'], $old, $key)) continue;
        $body = (string)@file_get_contents(__DIR__ . "/seed/$key.txt");
        if ($body !== '') { $s['body'] = $body; $s['updated'] = date('c'); }
        if (in_array((string)($s['subtitle'] ?? ''), DTM_SEED_OLD_SUBTITLES[$key] ?? [], true)) $s['subtitle'] = DTM_SEEDS[$key][2];
        if (in_array((string)($s['title'] ?? ''), DTM_SEED_OLD_TITLES[$key] ?? [], true)) $s['title'] = DTM_SEEDS[$key][1];
        if (($s['status'] ?? '') === 'idea' && !in_array($key, DTM_SEED_IDEA, true)) $s['status'] = 'ready'; // idea notes that became scripts
      }
    }
    return $list;
  });
}

// Seeded episodes that predate subtitles get theirs once. A subtitle Duck set (even blank) is kept.
function dtm_seed_subtitles(): void {
  $sub = function (array $s): ?string {
    foreach (DTM_SEEDS as $key => $row) if (dtm_row_is_seed($s, $key)) return $row[2];
    return null;
  };
  $need = false;
  foreach (dtm_json_read('scripts.json') as $s) if (!array_key_exists('subtitle', $s) && $sub($s) !== null) { $need = true; break; }
  if (!$need) return;
  dtm_json_update('scripts.json', function ($list) use ($sub) {
    foreach ($list as &$s) if (!array_key_exists('subtitle', $s) && ($t = $sub($s)) !== null) $s['subtitle'] = $t;
    return $list;
  });
}

function dtm_seed_scripts(): void {
  dtm_upgrade_seeds();
  dtm_seed_subtitles();
  $marker = dtm_data_dir() . '/scripts.seeded';
  $done = [];
  if (is_file($marker)) {
    $raw = trim((string)@file_get_contents($marker));
    $done = $raw === '' ? ['episode-00'] : (json_decode($raw, true) ?: ['episode-00']); // old empty marker = ep 0 seeded
  }
  $todo = array_diff(array_keys(DTM_SEEDS), $done);
  if (!$todo) return;
  dtm_json_update('scripts.json', function ($list) use ($todo) {
    foreach ($todo as $key) {
      [$ep, $title, $subtitle] = DTM_SEEDS[$key];
      foreach ($list as $s) if (dtm_row_is_seed($s, $key)) continue 2;
      $body = (string)@file_get_contents(__DIR__ . "/seed/$key.txt");
      if ($body === '') continue;
      // New scripts land in the library (no episode number); Duck decides when they become episodes.
      $kind = DTM_SEED_KINDS[$key] ?? 'episode';
      $list[] = ['id' => bin2hex(random_bytes(6)), 'seed' => $key, 'episode' => '', 'kind' => $kind, 'status' => in_array($key, DTM_SEED_IDEA, true) ? 'idea' : (in_array($key, DTM_SEED_DRAFT, true) ? 'draft' : (($kind === 'episode' || in_array($key, DTM_SEED_READY, true)) ? 'ready' : 'idea')), 'title' => $title, 'subtitle' => $subtitle, 'body' => $body, 'story_date' => DTM_SEED_DATES[$key] ?? '', 'updated' => date('c')];
    }
    return $list;
  });
  @file_put_contents($marker, json_encode(array_values(array_unique(array_merge($done, $todo)))));
}

const DTM_SCRIPT_STATUSES = ['idea' => 'Idea', 'draft' => 'Draft', 'ready' => 'Ready', 'recorded' => 'Recorded', 'published' => 'Published'];

// What a script is for (Duck, Nov 23): the main show ("episode", numbered in admin > Episodes) or a side story,
// listed in admin > Side Stories. Side stories never get episode numbers.
const DTM_SCRIPT_KINDS = ['episode' => 'Main episode', 'otr' => 'B-Sides', 'micswap' => 'Mic Swap', 'week' => 'Fresh Tracks', 'encore' => 'Encore', 'other' => 'Other side story'];
const DTM_SIDE_KINDS = ['otr', 'micswap', 'week', 'encore', 'other'];

// One-time move to "scripts library + episodes": tags seeded rows with their seed key, gives every script a
// status, keeps Episode 0 as an episode, and returns the other seeded scripts to the library (no number).
function dtm_scripts_migrate_v2(): void {
  $marker = dtm_data_dir() . '/scripts.v2';
  if (is_file($marker)) return;
  dtm_json_update('scripts.json', function ($list) {
    foreach ($list as &$s) {
      if (!isset($s['seed'])) foreach (DTM_SEEDS as $key => $row) if ($row[0] !== '' && (string)($s['episode'] ?? '') === $row[0]) { $s['seed'] = $key; break; }
      $ep = (string)($s['episode'] ?? '');
      if (!isset($s['status'])) $s['status'] = $ep === '0' ? 'recorded' : 'ready';
      if (isset($s['seed']) && $s['seed'] !== 'episode-00') $s['episode'] = '';
    }
    return $list;
  });
  @file_put_contents($marker, date('c'));
}

// One time: Fresh Tracks picks that shipped as Ready (Nov 23) move to Draft, unless Duck already changed them.
function dtm_seed_drafts_fix(): void {
  $marker = dtm_data_dir() . '/scripts.ftdraft';
  if (is_file($marker)) return;
  dtm_json_update('scripts.json', function ($list) {
    foreach ($list as &$s) {
      $key = (string)($s['seed'] ?? '');
      if (!in_array($key, DTM_SEED_DRAFT, true) || ($s['status'] ?? '') !== 'ready') continue;
      $fresh = (string)@file_get_contents(__DIR__ . "/seed/$key.txt");
      if (rtrim((string)$s['body']) === rtrim($fresh)) $s['status'] = 'draft';
    }
    return $list;
  });
  @file_put_contents($marker, date('c'));
}

// One time: the GTA 6 Fresh Track arrived as a Draft; Duck wants it first, so it moves to Ready (unless he changed it).
function dtm_seed_ready_fix(): void {
  $marker = dtm_data_dir() . '/scripts.gtaready';
  if (is_file($marker)) return;
  dtm_json_update('scripts.json', function ($list) {
    foreach ($list as &$s) if (($s['seed'] ?? '') === 'ft-gta6-content-id' && ($s['status'] ?? '') === 'draft') $s['status'] = 'ready';
    return $list;
  });
  @file_put_contents($marker, date('c'));
}

// One time (Duck, Nov 28): B-Sides get built from single stories with the picker in Side Stories, not pre-made.
// The two pre-made B-Sides go back to Drafts, the full Dave Matthews bus episode becomes a Draft (possible full
// episode), and the short bus story block is removed. Anything Duck already recorded or published is left alone.
function dtm_bsides_fix(): void {
  $marker = dtm_data_dir() . '/scripts.bsides1';
  if (is_file($marker)) return;
  dtm_json_update('scripts.json', function ($list) {
    $out = [];
    foreach ($list as $s) {
      $key = (string)($s['seed'] ?? '');
      if ($key === 'otr-dmb-bus' && !in_array($s['status'] ?? '', ['recorded', 'published'], true)) continue;
      if (in_array($key, ['otr-vol-1', 'otr-vol-2', 'story-dmb-bus'], true) && ($s['status'] ?? '') === 'ready') $s['status'] = 'draft';
      $out[] = $s;
    }
    return $out;
  });
  @file_put_contents($marker, date('c'));
}

// Off The Record is now called B-Sides (Duck, Nov 28). One time: rename stored titles that still say "Off The Record:".
function dtm_rename_bsides(): void {
  $marker = dtm_data_dir() . '/scripts.bsides-name';
  if (is_file($marker)) return;
  dtm_json_update('scripts.json', function ($l) {
    foreach ($l as &$x) if (preg_match('/^Off The Record:\s*/i', (string)($x['title'] ?? ''))) $x['title'] = preg_replace('/^Off The Record:\s*/i', 'B-Side: ', (string)$x['title']);
    return $l;
  });
  @touch($marker);
}

function dtm_scripts(): array {
  dtm_seed_scripts();
  dtm_rename_bsides();
  dtm_seed_drafts_fix();
  dtm_seed_ready_fix();
  dtm_bsides_fix();
  dtm_scripts_migrate_v2();
  $list = dtm_json_read('scripts.json');
  foreach ($list as &$s) { $s += ['episode' => '', 'status' => 'draft', 'subtitle' => '', 'kind' => 'episode', 'youtube' => '', 'date' => '', 'story_date' => '']; if (!isset(DTM_SCRIPT_KINDS[$s['kind']])) $s['kind'] = 'episode'; }
  usort($list, function ($a, $b) {
    $ea = (string)$a['episode']; $eb = (string)$b['episode'];
    if ($ea !== '' && $eb !== '') return strnatcmp($ea, $eb);
    if ($ea !== $eb) return $ea === '' ? 1 : -1;
    return strcmp((string)($b['updated'] ?? ''), (string)($a['updated'] ?? ''));
  });
  return $list;
}

function dtm_script(string $id): ?array {
  foreach (dtm_scripts() as $s) if (hash_equals($s['id'], $id)) return $s;
  return null;
}

// Scripts say "Episode [NUMBER]." after the theme. Once the script is on an episode, the reader shows the real number;
// until then [NUMBER] stays as a yellow cue.
function dtm_fill_episode_number(string $body, string $episode): string {
  return $episode === '' ? $body : str_replace('[NUMBER]', $episode, $body);
}

// Plain text -> reader HTML. "## " lines are headings; [ ... ] cues are highlighted. Everything is escaped.
function dtm_script_html(string $body): string {
  $out = [];
  foreach (preg_split('/\R/', $body) as $line) {
    $t = trim($line);
    if ($t === '') { $out[] = '<div class="gap"></div>'; continue; }
    if (str_starts_with($t, '## ')) { $out[] = '<h2>' . h(substr($t, 3)) . '</h2>'; continue; }
    // Quotes get a light tint so real quotes stand out while reading (Duck, Dec 4); cues stay yellow and untinted.
    $parts = preg_split('/(\[[^\]\n]{1,300}\])/', $t, -1, PREG_SPLIT_DELIM_CAPTURE);
    $html = '';
    foreach ($parts as $i => $part) {
      if ($i % 2 === 1) { $html .= '<span class="cue">' . h($part) . '</span>'; continue; }
      $html .= preg_replace('/(&quot;|“)(.+?)(&quot;|”)/u', '<span class="q">$1$2$3</span>', h($part));
    }
    $out[] = '<p>' . $html . '</p>';
  }
  return implode("\n", $out);
}
