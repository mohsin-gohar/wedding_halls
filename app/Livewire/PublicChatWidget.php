<?php

namespace App\Livewire;

use App\Support\ShiftWindows;
use Illuminate\Support\Str;
use Livewire\Component;

class PublicChatWidget extends Component
{
    public bool $isOpen = false;

    public string $newMessage = '';

    public array $messages = [];

    public function mount(): void
    {
        $this->initWelcomeMessage();
        $this->isOpen = request()->boolean('chat');
    }

    public function initWelcomeMessage(): void
    {
        $this->messages = [
            [
                'sender' => 'bot',
                'message' => "Assalamu Alaikum! Riwaj Grand Pakistan mein aap ka khush-aamdeed (Riwayat bhi, Jiddat bhi)!\n\nMain **Riwaj Grand AI Concierge** hoon. Main aap ko listed venues, shift timings, catering packages aur platform registration ke baray mein general guidance de sakta hoon.\n\nAap mujh se kuch bhi pooch saktay hain!",
                'time' => now()->format('h:i A'),
            ],
        ];
    }

    public function toggleChat(): void
    {
        $this->isOpen = ! $this->isOpen;
        if ($this->isOpen) {
            $this->dispatch('publicChatOpened');
        }
    }

    public function openChat(): void
    {
        $this->isOpen = true;
        $this->dispatch('publicChatOpened');
    }

    public function closeChat(): void
    {
        $this->isOpen = false;
    }

    public function resetConversation(): void
    {
        $this->initWelcomeMessage();
        $this->newMessage = '';
        $this->dispatch('publicChatOpened');
    }

    public function askQuickQuestion(string $question): void
    {
        $this->newMessage = $question;
        $this->sendMessage();
    }

    public function sendMessage(): void
    {
        $userText = trim($this->newMessage);
        if (empty($userText)) {
            return;
        }

        $this->validate([
            'newMessage' => 'required|string|min:1|max:1500',
        ]);

        // 1. Record User Message
        $this->messages[] = [
            'sender' => 'user',
            'message' => $userText,
            'time' => now()->format('h:i A'),
        ];

        $this->newMessage = '';

        // 2. Generate Intelligent Knowledge-Base Response
        $botReply = $this->generateAiReply($userText);

        $this->messages[] = [
            'sender' => 'bot',
            'message' => $botReply,
            'time' => now()->format('h:i A'),
        ];

        $this->dispatch('publicChatUpdated');
    }

    private function generateAiReply(string $input): string
    {
        $lower = Str::lower($input);

        // Greetings (using word boundaries for short tokens like 'hi', 'hey' so words like 'shift' don't false-match)
        if (preg_match('/\b(hi|hey|hello|salam|assalam|aoa|alaikum)\b|assalamu/i', $lower)) {
            return "Wa Alaikum Assalam wa Rahmatullahi wa Barakatuh!\n\nKhush-aamdeed! Main Riwaj Grand ka official AI Concierge hoon (Riwayat bhi, Jiddat bhi). Main platform ki maloomat mein aap ki madad kar sakta hoon. Aap mujh se:\n- 🏛️ Top Venues & Cities (Lahore, Karachi, Islamabad)\n- 📅 Shift Timings & Booking Process\n- 🍽️ Catering Packages & Bawarchi Menus\n- 📝 Wedding Hall Listing (Vendor SaaS)\nke baray mein pooch saktay hain.";
        }

        // Shifts & Timings
        if (preg_match('/\b(timing|timings|shift|shifts|hours|afternoon|evening|waqt|baje|slot)\b/i', $lower)) {
            $shiftSummary = ShiftWindows::summary(null);
            $fullDay = ShiftWindows::labelForSlot(null, 'FULL_DAY');

            return "Riwaj Grand ke tamaam partner venues standard operational shifts mein book hotay hain:\n\n1. ☀️ **Afternoon / Evening / Night:** {$shiftSummary}.\n2. 🏰 **Full Day (exclusive takeover):** {$fullDay}.\n\n⚡ **Single-Host Exclusivity:** Har shift mein poora hall sirf aik hi family ke liye exclusive hota hai, taake concurrency safe aur pur-waqar function ho.";
        }

        // Booking & Advance Payment
        if (preg_match('/\b(book|booking|advance|reserve|reservation|advance kitna|process|security|hold)\b/i', $lower)) {
            return "Riwaj Grand par shift reservation ka tareeqa:\n\n1. [Explore Venues](/venues) par published halls dekhein.\n2. Date, available shift aur guest count chunein.\n3. Hall ka written quote aur catering options check karein.\n4. **Advance aur balance:** deposit ka amount aur due dates har venue aur booking par mukhtalif ho sakte hain. Adaigi se pehle receipt process aur reservation terms tasdeeq karein.\n5. [Booking FAQs](/faqs) aur [Customer Booking Terms](/policies/customer-booking-terms) dekhein.";
        }

        // Vendor Onboarding / Hall Registration (Checked before generic hall search)
        if (preg_match('/\b(vendor|owner|register|list|add hall|partner|saas|admin|tenant|registration)\b/i', $lower)) {
            return "Kya aap wedding hall, marquee, ya event complex ke owner hain?\n\nRiwaj Grand ke platform par booking calendar aur business management tools ke baray mein [Venue Owner Services](/services) par dekhein. Current access aur subscription terms ki tasdeeq registration se pehle karein. Hall sirf owner ki ijazat aur administration approval ke baad publish hota hai.\n\n[List Your Wedding Hall](/register).";
        }

        // Venues, Cities & Search
        if (preg_match('/\b(venue|venues|hall|halls|lahore|karachi|islamabad|rawalpindi|faisalabad|marquee|banquet|complex|location)\b/i', $lower)) {
            return '[Explore Venues](/venues) directory mein published venues ko city, capacity aur date ke mutabiq filter karein. Listings aur availability real-time inventory par depend karte hain. Agar koi matching venue listed na ho, [Contact Us](/contact) ke zariye general inquiry kar sakte hain.';
        }

        // Catering, Food & Bawarchi
        if (preg_match('/\b(catering|food|khana|menu|menus|biryani|qorma|bbq|per head|bawarchi|sweet|dessert|price per head)\b/i', $lower)) {
            return 'Catering menu, per-head rate, facilities aur availability har venue ke mutabiq mukhtalif ho sakte hain. [Wedding Packages](/packages) aur [Catering Menus](/menus) par published options dekhein; budget estimator sirf indicative estimate deta hai, final quote nahi. Adaigi se pehle venue se written menu aur price confirm karein.';
        }

        // Contact, Office & Helpline
        if (preg_match('/\b(contact|phone|number|helpline|call|address|office|location|email|help)\b/i', $lower)) {
            return 'Aap [Contact Us](/contact) par inquiry form aur published contact details dekh sakte hain. Response time ki guarantee nahi di ja sakti.';
        }

        // Difference between Venue Chat and Public Chat
        if (preg_match('/\b(human|manager|hall manager|direct talk|venue chat|owner se baat)\b/i', $lower)) {
            return "Riwaj Grand par chat options:\n\n1. **Riwaj Grand Chatbot (Yahan):** platform-wide automated guidance.\n2. **Venue Desk Chat:** agar kisi published hall ke showcase par available ho, us venue se directly inquiry kar sakte hain. Voice notes sirf us waqt use karein jab feature enabled ho.";
        }

        // Thank you / Shukriya
        if (preg_match('/\b(shukriya|thanks|thank you|jazakallah|meherbani|great|good)\b/i', $lower)) {
            return 'Bohat shukriya! Riwaj Grand par aap ka aitmaad hamara fakhr hai. Agar aap ko kisi venue ya date availability ke baray mein mazeed poochna ho, toh main yahin dastyab hoon. Have a wonderful day!';
        }

        // Default Intelligent Fallback
        return "Main aap ke sawal ko behtar samajhne ki koshish kar raha hoon.\n\nAap mujh se in topics ke baray mein pooch saktay hain:\n- 🏛️ **'Lahore ke top banquets dikhayein'**\n- 📅 **'Shift timings kya hain?'**\n- 💳 **'Booking process aur advance policy kya hai?'**\n- 🍽️ **'Catering menu packages batayein'**\n- 📝 **'Apna hall kaise register karein?'**\n\nAap in mein se kisi bhi topic par pooch saktay hain!";
    }

    public function render()
    {
        return view('livewire.public-chat-widget');
    }
}
