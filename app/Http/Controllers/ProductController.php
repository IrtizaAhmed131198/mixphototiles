<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use App\Models\Product;
use App\Models\ProductImage;
use Yajra\DataTables\Facades\DataTables;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\Rule;

class ProductController extends Controller
{
    public function index()
    {
        if(!Auth::check()){
            return redirect()->route('home')->with('error', 'You must be logged in to access this page.');
        }

        if(in_array(Auth::user()->role, ['admin', 'super_admin'])) {
            return view('profile.frames');
        }else{
            abort(403);
        }

    }

    public function store(Request $request)
    {
        $request->validate([
            'name' => 'required|string|max:255',
            'slug' => 'required|string',
            'collection_category' => 'required|in:frames,tiles',
            'homepage_position' => ['nullable', 'integer', 'between:1,4', Rule::unique('products', 'homepage_position')],
            'price' => 'required|numeric',
            'indian_price' => 'nullable|numeric|min:0',
            'minimum_floor_price' => 'nullable|numeric|min:0|lte:price',
            'frame_note' => 'nullable|string|max:255',
            'indian_frame_note' => 'nullable|string|max:255',
            'discount' => 'required|numeric',
            'main_image' => 'required|image|mimes:jpeg,png,jpg,webp|max:2048',
            'no_coordinates_image' => 'required|image|mimes:jpeg,png,jpg,webp|max:2048',
            'coordinates_image' => 'required|image|mimes:jpeg,png,jpg,webp|max:2048',
            'status' => 'required|boolean',
        ], [
            'homepage_position.unique' => 'This homepage position is already assigned. Set that collection to Not highlighted before using this position.',
            'homepage_position.between' => 'Choose homepage position 1, 2, 3 or 4.',
        ]);

        // Ensure unique slug
        $slug = $request->slug;
        $originalSlug = $slug;
        $counter = 1;

        while (Product::where('slug', $slug)->exists()) {
            $slug = $originalSlug . '-' . $counter;
            $counter++;
        }

        // Directory to store images
        $uploadPath = public_path('uploads/frames');

        if (!file_exists($uploadPath)) {
            mkdir($uploadPath, 0777, true);
        }

        // Handle main image upload
        $mainImagePath = null;
        if ($request->hasFile('main_image')) {
            $mainImage = $request->file('main_image');
            $mainImageName = uniqid('main_') . '.' . $mainImage->getClientOriginalExtension();
            $mainImage->move($uploadPath, $mainImageName);
            $mainImagePath = 'uploads/frames/' . $mainImageName;
        }

        // Handle no coordinates image upload
        $noCordImagePath = null;
        if ($request->hasFile('no_coordinates_image')) {
            $noCordImage = $request->file('no_coordinates_image');
            $noCordImageName = uniqid('no_cord_') . '.' . $noCordImage->getClientOriginalExtension();
            $noCordImage->move($uploadPath, $noCordImageName);
            $noCordImagePath = 'uploads/frames/' . $noCordImageName;
        }

        // Handle coordinates image upload
        $cordImagePath = null;
        if ($request->hasFile('coordinates_image')) {
            $cordImage = $request->file('coordinates_image');
            $cordImageName = uniqid('cord_') . '.' . $cordImage->getClientOriginalExtension();
            $cordImage->move($uploadPath, $cordImageName);
            $cordImagePath = 'uploads/frames/' . $cordImageName;
        }

        // Save product to database
        $product = Product::create([
            'name' => $request->name,
            'slug' => $slug,
            'description' => $request->description,
            'price' => $request->price,
            'indian_price' => $request->indian_price,
            'minimum_floor_price' => $request->minimum_floor_price,
            'frame_note' => $request->frame_note,
            'indian_frame_note' => $request->indian_frame_note,
            'discount' => $request->discount ?? 0,
            'image' => $mainImagePath,
            'no_coordinates_image' => $noCordImagePath,
            'coordinates_image' => $cordImagePath,
            'status' => $request->status,
            'type' => 'collections',
            'collection_category' => $request->collection_category,
            'homepage_position' => $request->input('homepage_position'),
        ]);

        return redirect()->back()->with('success', 'Product created successfully!');
    }

    public function getData()
    {
        $products = Product::select('id', 'name', 'price', 'frame_note', 'discount', 'image', 'coordinates')
            ->where('type', 'collections');

        return DataTables::of($products)
            ->addColumn('id', function ($row) {
                static $counter = 0;
                $counter++;
                return $counter;
            })
            ->addColumn('image', function ($product) {
                $url = asset($product->image);
                return '<img src="'.$url.'" alt="Product Image" width="50" height="50">';
            })
            ->addColumn('price', function ($product) {
                return (int) round($product->price);
            })
            ->addColumn('discount', function ($product) {
                return (int) round($product->discount);
            })
            ->addColumn('coordinates', function ($product) {
                return !empty($product->coordinates)
                    ? '<span class="text-success">Coordinates have been added</span>'
                    : '<span class="text-danger">You need to add coordinates</span>';
            })
            ->addColumn('action', function ($product) {
                return '<button class="btn btn-sm btn-brand-dark edit-frame" data-id="'.$product->id.'">Edit</button>
                        <button class="btn btn-sm btn-brand-dark delete-product" data-id="'.$product->id.'">Delete</button>
                        <button class="btn btn-sm btn-brand-dark set-coordinates" data-id="'.$product->id.'" data-bs-toggle="modal"
                                    data-bs-target="#coordinates">Set Coordinates</button>';
            })
            ->rawColumns(['id', 'image', 'coordinates', 'action'])
            ->make(true);
    }

    public function edit($id)
    {
        $product = Product::findOrFail($id);

        $additionalImages = ProductImage::where('product_id', $id)->get();

        return response()->json([
            'id' => $product->id,
            'name' => $product->name,
            'slug' => $product->slug,
            'description' => $product->description,
            'price' => $product->price,
            'indian_price' => $product->indian_price,
            'minimum_floor_price' => $product->minimum_floor_price,
            'frame_note' => $product->frame_note,
            'indian_frame_note' => $product->indian_frame_note,
            'collection_category' => $product->collection_category ?? 'frames',
            'homepage_position' => $product->homepage_position,
            'discount' => $product->discount,
            'status' => $product->status,
            'main_image' => asset($product->image),
            'no_coordinates_image' => asset($product->no_coordinates_image),
            'coordinates_image' => asset($product->coordinates_image),
            // 'additional_images' => $additionalImages->map(function ($image) {
            //     return [
            //         'id' => $image->id,
            //         'url' => asset($image->image_path),
            //     ];
            // })
        ]);
    }

    public function update(Request $request, $id)
    {
        $request->validate([
            'name' => 'required|string|max:255',
            'slug' => 'required|string|max:255',
            'collection_category' => 'required|in:frames,tiles',
            'homepage_position' => ['nullable', 'integer', 'between:1,4', Rule::unique('products', 'homepage_position')->ignore((int) $id)],
            'description' => 'nullable|string',
            'price' => 'required|numeric|min:0',
            'indian_price' => 'nullable|numeric|min:0',
            'minimum_floor_price' => 'nullable|numeric|min:0|lte:price',
            'frame_note' => 'nullable|string|max:255',
            'indian_frame_note' => 'nullable|string|max:255',
            'discount' => 'nullable|numeric|min:0',
            'status' => 'required|in:0,1',
            'main_image' => 'nullable|image|mimes:jpeg,png,jpg,webp|max:2048',
            'no_coordinates_image' => 'nullable|image|mimes:jpeg,png,jpg,webp|max:2048',
            'coordinates_image' => 'nullable|image|mimes:jpeg,png,jpg,webp|max:2048',
        ], [
            'homepage_position.unique' => 'This homepage position is already assigned. Set that collection to Not highlighted before using this position.',
            'homepage_position.between' => 'Choose homepage position 1, 2, 3 or 4.',
        ]);

        $product = Product::findOrFail($id);

        // Ensure unique slug
        $slug = $request->slug;
        $originalSlug = $slug;
        $counter = 1;

        // Check for duplicate slug excluding current product
        while (Product::where('slug', $slug)->where('id', '!=', $id)->exists()) {
            $slug = $originalSlug . '-' . $counter;
            $counter++;
        }

        $product->name = $request->name;
        $product->slug = $slug;
        $product->description = $request->description;
        $product->collection_category = $request->collection_category;
        if ($request->has('homepage_position')) {
            $product->homepage_position = $request->input('homepage_position');
        }
        $product->price = $request->price;
        $product->indian_price = $request->indian_price;
        $product->minimum_floor_price = $request->minimum_floor_price;
        $product->frame_note = $request->frame_note;
        $product->indian_frame_note = $request->indian_frame_note;
        $product->discount = $request->discount ?? 0;
        $product->status = $request->status;

        $uploadPath = public_path('uploads/frames');

        if ($request->hasFile('main_image')) {
            $mainImage = $request->file('main_image');
            $mainImageName = uniqid('main_') . '.' . $mainImage->getClientOriginalExtension();
            $mainImage->move($uploadPath, $mainImageName);
            $product->image = 'uploads/frames/' . $mainImageName;
        }

        if ($request->hasFile('no_coordinates_image')) {
            $noCordImage = $request->file('no_coordinates_image');
            $noCordImageName = uniqid('no_cord_') . '.' . $noCordImage->getClientOriginalExtension();
            $noCordImage->move($uploadPath, $noCordImageName);
            $product->no_coordinates_image = 'uploads/frames/' . $noCordImageName;
        }

        if ($request->hasFile('coordinates_image')) {
            $cordImage = $request->file('coordinates_image');
            $cordImageName = uniqid('cord_') . '.' . $cordImage->getClientOriginalExtension();
            $cordImage->move($uploadPath, $cordImageName);
            $product->coordinates_image = 'uploads/frames/' . $cordImageName;
        }

        $product->save();

        return redirect()->back()->with('success', 'Product updated successfully!');
    }

    public function deleteAdditionalImage($id)
    {
        $image = ProductImage::find($id);

        if ($image) {
            // Optionally delete the physical file
            if (file_exists(public_path($image->image_path))) {
                unlink(public_path($image->image_path));
            }

            $image->delete();

            return response()->json([
                'success' => true,
                'message' => 'Image deleted successfully'
            ]);
        }

        return response()->json([
            'success' => false,
            'message' => 'Image not found'
        ]);
    }

    public function destroy($id)
    {
        $product = Product::find($id);

        if (!$product) {
            return response()->json([
                'success' => false,
                'message' => 'Product not found.'
            ]);
        }

        // Delete main image file
        $mainImagePath = public_path('uploads/frames/' . $product->image);
        if (file_exists($mainImagePath)) {
            unlink($mainImagePath);
        }

        // Delete all additional images from database and storage
        $additionalImages = ProductImage::where('product_id', $id)->get();
        foreach ($additionalImages as $image) {
            $imagePath = public_path($image->image_path);
            if (file_exists($imagePath)) {
                unlink($imagePath);
            }
            $image->delete();
        }

        // Delete the product record
        $product->delete();

        return response()->json([
            'success' => true,
            'message' => 'Product deleted successfully.'
        ]);
    }

    public function getProductImage(Request $request)
    {
        $product = Product::find($request->id);

        if ($product && $product->coordinates_image) {
            return response()->json(['success' => true, 'image_url' => asset($product->coordinates_image)]);
        }
    }

    public function post_coordinates(Request $request)
    {
        $request->validate([
            'id' => 'required|exists:products,id',
            'coordinates' => 'required|json'
        ]);

        // Retrieve product using Eloquent
        $product = Product::find($request->id);

        if (!$product) {
            return response()->json(['success' => false, 'message' => 'Product not found.'], 404);
        }

        // Save coordinates
        $product->coordinates = $request->coordinates;
        $product->save();

        return response()->json(['success' => true, 'message' => 'Coordinates saved successfully.']);
    }
}
