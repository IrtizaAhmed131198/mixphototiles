<?php

namespace App\Http\Controllers;

use App\Models\Contact;
use App\Models\Product;
use App\Models\Testimonial;
use Illuminate\Http\Request;
use App\Mail\ContactUserMail;
use App\Mail\ContactAdminMail;
use Illuminate\Support\Facades\Mail;

class PagesController extends Controller
{
    public function index()
    {
        $hasAssignedPositions = Product::where('type', 'collections')
            ->whereBetween('homepage_position', [1, 4])
            ->exists();

        $productsQuery = Product::where('type', 'collections')
            ->where('status', 1)
            ->where('coordinates', '!=', null)
            ->whereNotIn('coordinates', ['', '[]', 'null']);

        if ($hasAssignedPositions) {
            $productsQuery->whereBetween('homepage_position', [1, 4])
                ->orderBy('homepage_position')
                ->orderBy('id');
        } else {
            $productsQuery->orderByDesc('id');
        }

        $products = $productsQuery->limit(4)->get();

        $featuredTestimonial = Testimonial::where('status', 1)
            ->where('is_featured', 1)
            ->orderBy('sort_order', 'asc')
            ->first();

        if (!$featuredTestimonial) {
            $featuredTestimonial = Testimonial::where('status', 1)->orderBy('sort_order', 'asc')->first();
        }

        $standardTestimonials = Testimonial::where('status', 1)
            ->when($featuredTestimonial, function ($q) use ($featuredTestimonial) {
                return $q->where('id', '!=', $featuredTestimonial->id);
            })
            ->orderBy('sort_order', 'asc')
            ->take(20)
            ->get();

        return view('welcome', compact('products', 'featuredTestimonial', 'standardTestimonials'));
    }

    public function privacy()
    {
        return view('privacy');
    }

    public function refund()
    {
        return view('refund');
    }

    public function shipping()
    {
        return view('shipping');
    }

    public function terms()
    {
        return view('terms');
    }

    public function noNails()
    {
        return view('no-nails');
    }

    public function faq()
    {
        abort(403);
        return view('faq');
    }

    public function contact()
    {
        return view('contact');
    }

    public function submit(Request $request)
    {
        $data = $request->validate([
            'name' => 'required',
            'phone' => 'required',
            'email' => 'required',
            'message' => 'nullable',
        ]);

        $data['ip'] = $request->ip();

        Contact::create($data);

        // Send to Admin
        Mail::to(env('MAIL_USERNAME'))->send(new ContactAdminMail($data));

        // Send to User
        Mail::to($data['email'])->send(new ContactUserMail($data));

        return redirect()->route('contact')->with('success', 'Thank you for contacting us!');
    }
}
