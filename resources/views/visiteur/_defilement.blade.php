{{-- Défilement infini des cartes pour un visiteur. $extra : paramètres de requête supplémentaires (ex. « &user=5 »). --}}
@if($posts->hasMorePages())
<div class="text-center mt-6" x-data="{loading:false, page:{{ $posts->currentPage()+1 }}, done:false, seen:@js($posts->pluck('id')->all())}"
     x-intersect="if(loading||done)return;loading=true;fetch('{{ route('visiteur.more') }}?page='+page+'{{ $extra }}',{headers:{'Accept':'application/json'}}).then(r=>r.json()).then(d=>{(d.data||[]).forEach(p=>{if(seen.includes(p.id))return;seen.push(p.id);const el=document.createElement('div');el.innerHTML=p.html||'';if(el.firstElementChild)document.getElementById('feed-list').appendChild(el.firstElementChild)});if(d.current_page>=d.last_page)done=true;else page=d.current_page+1;loading=false}).catch(()=>{loading=false})">
    <div x-show="!done" class="spinner spinner-sm mx-auto"></div>
    <a x-show="done" x-cloak href="{{ route('auth.register', ['next' => request()->getRequestUri()]) }}" class="btn btn-primary">{{ __('Rejoignez-nous pour en voir plus') }}</a>
</div>
@endif
