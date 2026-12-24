<?php

/**
 * Ciblage d'un boost (comme sur Facebook : lieu, catégorie de personnes, centres d'intérêt).
 *
 * - interests  : centres d'intérêt proposés à l'inscription et dans le profil ; les mots-clés servent à deviner ce que
 *                les membres regardent (le contenu des publications vues, aimées ou enregistrées → score par intérêt).
 * - countries  : pays, reconnus par l'indicatif du numéro de téléphone (identifiant de connexion de chaque membre).
 * - regions    : départements/régions, reconnus par la ville du profil (liste de villes par région).
 * - categories : catégories de personnes, déduites du profil et de l'activité (voir AudienceTargeting::flagsOf).
 */
return [
    'interests' => [
        'musique'    => ['Musique et danse', ['musique', 'music', 'chanson', 'clip', 'concert', 'rap', 'afrobeat', 'coupé-décalé', 'coupe decale', 'dj ', 'danse', 'album', 'chanteur', 'chanteuse', 'gospel']],
        'football'   => ['Football et sport', ['football', 'foot ', 'match', 'ligue des champions', 'écureuils', 'ecureuils', 'but ', 'gardien', 'sport', 'basket', 'athlétisme', 'boxe', 'fitness', 'entraînement', 'can 20']],
        'mode'       => ['Mode et beauté', ['mode', 'fashion', 'beauté', 'beaute', 'maquillage', 'coiffure', 'tresses', 'pagne', 'wax', 'couture', 'styliste', 'parfum', 'cosmétique', 'cosmetique', 'perruque', 'tenue']],
        'business'   => ['Business et entrepreneuriat', ['business', 'entrepreneur', 'entreprise', 'commerce', 'vente', 'boutique', 'client', 'marketing', 'startup', 'investir', 'investissement', 'finance', 'argent', 'prix', 'promo', 'grossiste']],
        'tech'       => ['Technologie et internet', ['technologie', 'tech ', 'smartphone', 'téléphone', 'application', 'ordinateur', 'programmation', 'code ', 'intelligence artificielle', ' ia ', 'logiciel', 'internet', 'crypto', 'wifi', 'tutoriel']],
        'cuisine'    => ['Cuisine et gastronomie', ['cuisine', 'recette', 'repas', 'plat ', 'riz', 'sauce', 'pâte', 'igname', 'poisson', 'poulet', 'restaurant', 'pâtisserie', 'gâteau', 'gateau', 'boisson', 'jus ']],
        'education'  => ['Éducation et études', ['école', 'ecole', 'étudiant', 'etudiant', 'université', 'universite', 'examen', 'bac ', 'bourse', 'cours ', 'formation', 'concours', 'diplôme', 'diplome', 'apprendre', 'révision']],
        'sante'      => ['Santé et bien-être', ['santé', 'sante', 'médecin', 'medecin', 'hôpital', 'hopital', 'maladie', 'médicament', 'nutrition', 'bien-être', 'bien-etre', 'yoga', 'régime', 'vaccin', 'paludisme']],
        'spiritualite' => ['Foi et spiritualité', ['dieu', 'prière', 'priere', 'église', 'eglise', 'jésus', 'jesus', 'bible', 'coran', 'mosquée', 'mosquee', 'culte', 'louange', 'béni', 'amen']],
        'humour'     => ['Humour et divertissement', ['humour', 'drôle', 'drole', 'blague', 'comédie', 'comedie', 'sketch', 'rire', 'mdr', 'lol', 'challenge', 'tiktok', 'buzz']],
        'actualites' => ['Actualités et société', ['actualité', 'actualite', 'info ', 'politique', 'gouvernement', 'président', 'president', 'élection', 'election', 'journal', 'société', 'police', 'communiqué']],
        'cinema'     => ['Films et séries', ['film', 'série', 'serie', 'cinéma', 'cinema', 'nollywood', 'acteur', 'actrice', 'netflix', 'téléfilm', 'telenovela', 'bande-annonce']],
        'agriculture' => ['Agriculture et élevage', ['agriculture', 'agriculteur', 'champ', 'récolte', 'recolte', 'élevage', 'elevage', 'maïs', 'mais ', 'manioc', 'cacao', 'coton', 'engrais', 'semence', 'ferme']],
        'immobilier' => ['Immobilier et maison', ['immobilier', 'maison', 'terrain', 'parcelle', 'location', 'appartement', 'villa', 'loyer', 'construction', 'décoration', 'decoration', 'meuble']],
        'voyage'     => ['Voyage et tourisme', ['voyage', 'tourisme', 'vacances', 'hôtel', 'hotel', 'avion', 'visa', 'plage', 'destination', 'vol ', 'excursion', 'billet d']],
        'auto'       => ['Auto et moto', ['voiture', 'auto ', 'moto', 'zémidjan', 'zemidjan', 'camion', 'garage', 'mécanique', 'mecanique', 'pneu', 'permis']],
        'jeux'       => ['Jeux vidéo et jeux', ['jeu ', 'jeux', 'gaming', 'gamer', 'playstation', 'fifa', 'échecs', 'echecs', 'puzzle', 'quiz', 'manette']],
        'art'        => ['Art et culture', ['art ', 'artiste', 'peinture', 'sculpture', 'culture', 'tradition', 'histoire', 'patrimoine', 'théâtre', 'theatre', 'livre', 'poésie', 'poesie', 'écriture']],
        'famille'    => ['Famille et enfants', ['famille', 'enfant', 'bébé', 'bebe', 'maman', 'papa', 'mariage', 'grossesse', 'éducation des enfants', 'parent', 'naissance', 'couple']],
        'emploi'     => ['Emploi et carrière', ['emploi', 'recrutement', 'offre d\'emploi', 'cv ', 'stage', 'carrière', 'carriere', 'candidature', 'entretien', 'salaire', 'poste ']],
    ],

    // Pays (reconnus par l'indicatif du numéro de téléphone)
    'countries' => [
        'BJ' => ['Bénin', '229'], 'TG' => ['Togo', '228'], 'CI' => ['Côte d\'Ivoire', '225'], 'SN' => ['Sénégal', '221'],
        'NG' => ['Nigeria', '234'], 'GH' => ['Ghana', '233'], 'BF' => ['Burkina Faso', '226'], 'ML' => ['Mali', '223'],
        'NE' => ['Niger', '227'], 'CM' => ['Cameroun', '237'], 'GN' => ['Guinée', '224'], 'GA' => ['Gabon', '241'],
        'CG' => ['Congo', '242'], 'CD' => ['RD Congo', '243'], 'MA' => ['Maroc', '212'], 'FR' => ['France', '33'],
    ],

    // Régions du Bénin (département → villes principales, comparées sans accents ni majuscules à la ville du profil)
    'regions' => [
        'bj-littoral'  => ['Bénin · Littoral (Cotonou)', ['cotonou']],
        'bj-atlantique' => ['Bénin · Atlantique', ['abomey-calavi', 'calavi', 'ouidah', 'allada', 'toffo', 'zè', 'ze', 'godomey', 'tori-bossito', 'kpomassè', 'so-ava', 'cococodji']],
        'bj-oueme'     => ['Bénin · Ouémé (Porto-Novo)', ['porto-novo', 'porto novo', 'sèmè-podji', 'seme-podji', 'seme', 'adjarra', 'avrankou', 'dangbo', 'adjohoun', 'akpro-missérété']],
        'bj-plateau'   => ['Bénin · Plateau', ['pobè', 'pobe', 'kétou', 'ketou', 'sakété', 'sakete', 'adja-ouèrè', 'ifangni']],
        'bj-mono'      => ['Bénin · Mono', ['lokossa', 'grand-popo', 'comè', 'come', 'athiémé', 'athieme', 'bopa', 'houéyogbé']],
        'bj-couffo'    => ['Bénin · Couffo', ['aplahoué', 'aplahoue', 'dogbo', 'klouékanmè', 'djakotomey', 'lalo', 'toviklin']],
        'bj-zou'       => ['Bénin · Zou', ['abomey', 'bohicon', 'za-kpota', 'zogbodomey', 'covè', 'cove', 'djidja', 'ouinhi', 'agbangnizoun']],
        'bj-collines'  => ['Bénin · Collines', ['dassa-zoumè', 'dassa', 'savalou', 'glazoué', 'glazoue', 'savè', 'save', 'bantè', 'ouèssè']],
        'bj-borgou'    => ['Bénin · Borgou (Parakou)', ['parakou', 'nikki', 'bembèrèkè', 'bembereke', 'tchaourou', 'kalalé', 'n\'dali', 'sinendé']],
        'bj-alibori'   => ['Bénin · Alibori', ['kandi', 'malanville', 'banikoara', 'gogounou', 'karimama', 'segbana']],
        'bj-atacora'   => ['Bénin · Atacora', ['natitingou', 'tanguiéta', 'tanguieta', 'boukoumbé', 'kouandé', 'kouande', 'matéri', 'materi', 'cobly']],
        'bj-donga'     => ['Bénin · Donga', ['djougou', 'bassila', 'copargo', 'ouaké', 'ouake']],

        // Togo
        'tg-maritime'  => ['Togo · Maritime (Lomé)', ['lome', 'lomé', 'tsévié', 'tsevie', 'aneho', 'aného', 'vogan', 'tabligbo', 'kpalime', 'kpalimé']],
        'tg-plateaux'  => ['Togo · Plateaux', ['atakpame', 'atakpamé', 'badou', 'notse', 'notsé', 'amlame', 'kpele']],
        'tg-centrale'  => ['Togo · Centrale', ['sokode', 'sokodé', 'tchamba', 'bassar', 'sotouboua']],
        'tg-kara'      => ['Togo · Kara', ['kara', 'niamtougou', 'bafilo', 'pagouda', 'kante', 'kanté']],
        'tg-savanes'   => ['Togo · Savanes', ['dapaong', 'mango', 'tandjoare', 'cinkasse', 'cinkassé']],

        // Côte d'Ivoire
        'ci-abidjan'   => ['Côte d\'Ivoire · Abidjan', ['abidjan', 'cocody', 'yopougon', 'abobo', 'treichville', 'marcory', 'koumassi', 'adjame', 'adjamé', 'port-bouet', 'bingerville']],
        'ci-yamoussoukro' => ['Côte d\'Ivoire · Yamoussoukro', ['yamoussoukro', 'toumodi', 'tiebissou']],
        'ci-bouake'    => ['Côte d\'Ivoire · Bouaké et centre', ['bouake', 'bouaké', 'katiola', 'sakassou', 'beoumi']],
        'ci-ouest'     => ['Côte d\'Ivoire · Ouest', ['man', 'daloa', 'gagnoa', 'duekoue', 'duékoué', 'soubre', 'soubré', 'guiglo']],
        'ci-nord'      => ['Côte d\'Ivoire · Nord', ['korhogo', 'ferkessedougou', 'boundiali', 'odienne', 'odienné']],
        'ci-sud'       => ['Côte d\'Ivoire · Sud et littoral', ['san-pedro', 'san pedro', 'sassandra', 'grand-bassam', 'aboisso', 'dabou', 'jacqueville']],

        // Sénégal
        'sn-dakar'     => ['Sénégal · Dakar', ['dakar', 'pikine', 'guediawaye', 'guédiawaye', 'rufisque', 'parcelles assainies', 'yoff']],
        'sn-thies'     => ['Sénégal · Thiès', ['thies', 'thiès', 'mbour', 'tivaouane', 'saly', 'joal']],
        'sn-nord'      => ['Sénégal · Saint-Louis et nord', ['saint-louis', 'saint louis', 'richard-toll', 'podor', 'matam', 'louga']],
        'sn-centre'    => ['Sénégal · Centre', ['kaolack', 'fatick', 'diourbel', 'touba', 'mbacke', 'mbacké', 'kaffrine']],
        'sn-sud'       => ['Sénégal · Sud (Casamance)', ['ziguinchor', 'kolda', 'sedhiou', 'sédhiou', 'bignona', 'tambacounda', 'kedougou', 'kédougou']],

        // Burkina Faso, Mali, Niger, Cameroun : les principales villes
        'bf-centre'    => ['Burkina Faso · Ouagadougou', ['ouagadougou', 'ouaga', 'ziniare', 'koudougou']],
        'bf-hauts-bassins' => ['Burkina Faso · Bobo-Dioulasso', ['bobo-dioulasso', 'bobo dioulasso', 'banfora', 'orodara']],
        'bf-autres'    => ['Burkina Faso · Autres régions', ['ouahigouya', 'kaya', 'fada n\'gourma', 'tenkodogo', 'dedougou', 'dédougou', 'gaoua', 'dori']],
        'ml-bamako'    => ['Mali · Bamako', ['bamako', 'kati', 'koulikoro']],
        'ml-autres'    => ['Mali · Autres régions', ['sikasso', 'segou', 'ségou', 'mopti', 'kayes', 'gao', 'tombouctou', 'koutiala', 'san']],
        'ne-niamey'    => ['Niger · Niamey', ['niamey', 'tillaberi', 'tillabéri', 'dosso']],
        'ne-autres'    => ['Niger · Autres régions', ['maradi', 'zinder', 'tahoua', 'agadez', 'diffa']],
        'cm-douala'    => ['Cameroun · Douala', ['douala', 'bonaberi', 'bonabéri']],
        'cm-yaounde'   => ['Cameroun · Yaoundé', ['yaounde', 'yaoundé', 'mbalmayo', 'obala']],
        'cm-autres'    => ['Cameroun · Autres régions', ['bafoussam', 'bamenda', 'garoua', 'maroua', 'ngaoundere', 'ngaoundéré', 'buea', 'limbe', 'limbé', 'kribi', 'dschang', 'ebolowa', 'bertoua']],
    ],

    // Catégories de personnes : clé => [libellé, explication]
    'categories' => [
        'students'      => ['Étudiants et élèves', 'ont renseigné des études en cours'],
        'workers'       => ['Personnes en activité', 'ont renseigné un emploi actuel'],
        'entrepreneurs' => ['Entrepreneurs et commerçants', 'gèrent une page ou vendent sur la Marketplace'],
        'creators'      => ['Créateurs de contenu', 'publient régulièrement'],
        'single'        => ['Célibataires', 'situation amoureuse : célibataire'],
        'couples'       => ['En couple ou mariés', 'situation amoureuse : en couple, fiancé(e) ou marié(e)'],
        'job_seekers'   => ['Chercheurs d\'emploi', 'ont consulté des offres d\'emploi ou postulé'],
        'new_members'   => ['Nouveaux membres', 'inscrits depuis moins de 30 jours'],
    ],

    // Intérêt deviné : score minimum (publications vues = 1, aimées/enregistrées/commentées = 3) sur 30 jours
    'inferred_min_score' => 6,
];
