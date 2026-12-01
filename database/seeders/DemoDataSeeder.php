<?php
namespace Database\Seeders;

use App\Models\User;
use App\Models\Post;
use App\Models\Friendship;
use App\Models\Follow;
use App\Models\Wallet;
use App\Models\Page;
use App\Models\Group;
use App\Models\Event;
use App\Models\MarketplaceListing;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Carbon\Carbon;

class DemoDataSeeder extends Seeder
{
    public function run(): void
    {
        $this->command->info('Création des données de démonstration…');

        // Utilisateurs démo
        $users = [];
        $demoProfiles = [
            ['first_name'=>'Aminata', 'last_name'=>'Kouyaté',   'username'=>'aminata.k',    'email'=>'aminata@demo.com',  'city'=>'Abidjan',       'gender'=>'female'],
            ['first_name'=>'Ibrahim', 'last_name'=>'Traoré',    'username'=>'ibrahim.t',    'email'=>'ibrahim@demo.com',  'city'=>'Dakar',         'gender'=>'male'],
            ['first_name'=>'Fatoumata','last_name'=>'Diallo',   'username'=>'fato.diallo',  'email'=>'fato@demo.com',     'city'=>'Conakry',       'gender'=>'female'],
            ['first_name'=>'Moussa',  'last_name'=>'Coulibaly', 'username'=>'moussa.c',     'email'=>'moussa@demo.com',   'city'=>'Bamako',        'gender'=>'male'],
            ['first_name'=>'Aïssatou','last_name'=>'Barry',     'username'=>'aissatou.b',   'email'=>'aissatou@demo.com', 'city'=>'Conakry',       'gender'=>'female'],
            ['first_name'=>'Kwame',   'last_name'=>'Mensah',    'username'=>'kwame.m',      'email'=>'kwame@demo.com',    'city'=>'Accra',         'gender'=>'male'],
            ['first_name'=>'Nadia',   'last_name'=>'El Fassi',  'username'=>'nadia.f',      'email'=>'nadia@demo.com',    'city'=>'Casablanca',    'gender'=>'female'],
            ['first_name'=>'Jean-Paul','last_name'=>'Mbeki',    'username'=>'jp.mbeki',     'email'=>'jp@demo.com',       'city'=>'Douala',        'gender'=>'male'],
            ['first_name'=>'Mariam',  'last_name'=>'Sangare',   'username'=>'mariam.s',     'email'=>'mariam@demo.com',   'city'=>'Abidjan',       'gender'=>'female'],
            ['first_name'=>'Souleymane','last_name'=>'Cissé',   'username'=>'souleymane.c', 'email'=>'souleymane@demo.com','city'=>'Bamako',       'gender'=>'male'],
        ];

        foreach ($demoProfiles as $profile) {
            $user = User::firstOrCreate(
                ['email' => $profile['email']],
                [
                    ...collect($profile)->except('city')->all(),
                    'password'          => Hash::make('Demo@2024!'),
                    'email_verified_at' => now(),
                    'bio'               => "Bonjour ! Je suis {$profile['first_name']}, basé(e) à {$profile['city']}.",
                    'current_city'      => $profile['city'],
                    'birth_date'        => Carbon::now()->subYears(rand(20,45))->subDays(rand(0,365)),
                    'is_active'         => true,
                    'theme'             => rand(0,1) ? 'orange' : 'blue',
                    'language'          => 'fr',
                ]
            );
            $user->assignRole('user');
            if (!$user->wallet) Wallet::create(['user_id' => $user->id, 'balance' => rand(0, 50000)]);
            $users[] = $user;
        }

        // Amitiés
        $admin = User::where('username','admin')->first();
        $demo  = User::where('username','demouser')->first();
        foreach ($users as $user) {
            Friendship::firstOrCreate(['sender_id'=>$admin->id,'receiver_id'=>$user->id],['status'=>'accepted','accepted_at'=>now()]);
            if ($demo && $demo->id !== $user->id) {
                Follow::firstOrCreate(['follower_id'=>$demo->id,'following_id'=>$user->id]);
            }
        }
        // Amitiés entre démos
        for ($i = 0; $i < count($users) - 1; $i++) {
            Friendship::firstOrCreate(
                ['sender_id'=>$users[$i]->id,'receiver_id'=>$users[$i+1]->id],
                ['status'=>'accepted','accepted_at'=>now()]
            );
        }

        // Publications
        $postContents = [
            "Bonjour à tous ! Ravi d'être sur Attasa Book 🎉 #AttasaBook",
            "Belle journée aujourd'hui à {$users[0]->current_city} ! Le soleil brille 🌞 #BelleVie",
            "Je viens de publier un nouvel article sur l'entrepreneuriat en Afrique. N'hésitez pas à le lire et à partager vos avis ! 💼 #Business #Afrique",
            "Qui est intéressé par un groupe de lecture ? Nous pouvons commencer par un roman africain contemporain 📚 #Lecture #Culture",
            "La technologie transforme l'Afrique. Parlons de l'avenir de l'IA sur notre continent 🤖 #Tech #Innovation",
            "Photo de famille du week-end 📸 Beaux moments à partager avec vous tous !",
            "Recette du jour : Poulet yassa fait maison 🍗 Régal assuré ! #Cuisine #FoodLovers",
            "Félicitations à l'équipe qui a remporté le tournoi ce week-end ! 🏆 Quelle performance !",
            "Pensée du jour : 'Le succès n'est pas final, l'échec n'est pas fatal : c'est le courage de continuer qui compte.' ✨",
            "Nouvelle formation en ligne disponible sur le développement web ! 💻 #Coding #Formation",
        ];

        foreach ($users as $i => $user) {
            if ($i < count($postContents)) {
                Post::firstOrCreate(
                    ['user_id' => $user->id, 'content' => $postContents[$i]],
                    [
                        'type'           => 'text',
                        'privacy'        => 'public',
                        'postable_type'  => 'App\\Models\\User',
                        'postable_id'    => $user->id,
                        'published_at'   => now()->subHours(rand(1, 72)),
                    ]
                );
            }
        }

        // Pages
        $pages = [
            ['name'=>'Attasa Tech','category'=>'Entreprise','description'=>'Solutions tech pour l\'Afrique','user_id'=>$users[0]->id],
            ['name'=>'Cuisine Africaine','category'=>'Personnalité publique','description'=>'Recettes africaines traditionnelles et modernes','user_id'=>$users[1]->id],
            ['name'=>'Startup Africa News','category'=>'Média','description'=>'Actualités startups et entrepreneuriat','user_id'=>$users[2]->id],
        ];

        foreach ($pages as $pageData) {
            $page = Page::firstOrCreate(
                ['name' => $pageData['name']],
                [
                    ...$pageData,
                    'slug'         => Str::slug($pageData['name']),
                    'is_published' => true,
                    'followers_count' => rand(100, 5000),
                ]
            );
            $page->admins()->firstOrCreate(['user_id' => $pageData['user_id']], ['role' => 'admin']);
        }

        // Groupes
        $groups = [
            ['name'=>'Développeurs Afrique','privacy'=>'public','description'=>'Communauté dev francophone africaine','user_id'=>$users[0]->id,'members_count'=>847],
            ['name'=>'Entrepreneurs CI','privacy'=>'private','description'=>'Réseau entrepreneurs Côte d\'Ivoire','user_id'=>$users[3]->id,'members_count'=>234],
            ['name'=>'Cuisine du Terroir','privacy'=>'public','description'=>'Partage de recettes traditionnelles','user_id'=>$users[6]->id,'members_count'=>1205],
        ];

        foreach ($groups as $groupData) {
            $group = Group::firstOrCreate(
                ['name' => $groupData['name']],
                [
                    ...$groupData,
                    'slug'       => Str::slug($groupData['name']),
                    'category'   => 'Communauté',
                    'approval'   => 'auto',
                    'is_active'  => true,
                ]
            );
            $group->members()->firstOrCreate(['user_id'=>$groupData['user_id']],['role'=>'admin','status'=>'approved','approved_at'=>now()]);
        }

        // Événements
        $events = [
            ['title'=>'Forum Tech Abidjan 2024','starts_at'=>now()->addDays(15),'location_name'=>'Hotel Ivoire, Abidjan','type'=>'in_person','privacy'=>'public','user_id'=>$users[0]->id],
            ['title'=>'Webinar : Financer votre startup','starts_at'=>now()->addDays(7),'type'=>'online','online_link'=>'https://meet.example.com/financer','privacy'=>'public','user_id'=>$users[2]->id],
        ];

        foreach ($events as $eventData) {
            Event::firstOrCreate(
                ['title' => $eventData['title']],
                [
                    ...$eventData,
                    'slug'         => Str::slug($eventData['title']),
                    'ends_at'      => Carbon::parse($eventData['starts_at'])->addHours(3),
                    'going_count'  => rand(10, 200),
                    'interested_count' => rand(50, 500),
                    'eventable_type' => 'App\\Models\\User',
                    'eventable_id'   => $eventData['user_id'],
                ]
            );
        }

        // Annonces Marketplace
        $listings = [
            ['title'=>'iPhone 14 Pro Max 256GB','price'=>750000,'category'=>'Électronique','condition'=>'like_new','location_name'=>'Abidjan, Cocody','user_id'=>$users[1]->id],
            ['title'=>'Toyota Corolla 2018','price'=>8500000,'category'=>'Véhicules','condition'=>'good','location_name'=>'Dakar, Plateau','user_id'=>$users[3]->id],
            ['title'=>'Bureau ergonomique en bois','price'=>185000,'category'=>'Maison & Jardin','condition'=>'new','location_name'=>'Abidjan, Marcory','user_id'=>$users[5]->id],
            ['title'=>'Cours de guitare en ligne','price'=>25000,'category'=>'Services','location_name'=>'En ligne','user_id'=>$users[7]->id],
        ];

        foreach ($listings as $listingData) {
            MarketplaceListing::firstOrCreate(
                ['title' => $listingData['title'], 'user_id' => $listingData['user_id']],
                [
                    ...$listingData,
                    'currency'    => 'XOF',
                    'status'      => 'active',
                    'description' => "Excellente {$listingData['title']} disponible. Contactez-moi pour plus d'informations.",
                    'views_count' => rand(10, 500),
                ]
            );
        }

        $this->command->info('✅ Données de démonstration créées avec succès !');
        $this->command->table(
            ['Ressource', 'Créé'],
            [
                ['Utilisateurs démo', count($users)],
                ['Amitiés',           count($users)],
                ['Publications',      min(count($users), count($postContents))],
                ['Pages',             count($pages)],
                ['Groupes',           count($groups)],
                ['Événements',        count($events)],
                ['Annonces',          count($listings)],
            ]
        );
    }
}
