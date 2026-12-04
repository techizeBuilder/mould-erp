<?php

namespace App\Http\Controllers;

use App\Models\BillUpload;
use App\Support\BillReader;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;

/**
 * The gateman's screen: photograph a bill and send it. The photo is stored privately with the upload date / time
 * and who uploaded it, then read by AI (BillReader) and put in accounts' review list.
 */
class BillUploadController extends Controller
{
    public function create(Request $request)
    {
        return view('bill-upload.create', [
            'recent' => BillUpload::where('uploaded_by', $request->user()->id)->latest('uploaded_at')->limit(10)->get(),
        ]);
    }

    public function store(Request $request)
    {
        // The gateman only takes the photo. The side (to pay / to receive), party, bill no., date and amount
        // are read from it by BillReader; until then a bill counts as one we have to pay, the usual case at the gate.
        $data = $request->validate([
            'photo' => ['required', 'file', 'mimes:jpg,jpeg,png,webp,heic,heif', 'max:10240'],
        ], [
            'photo.required' => 'Take a photo of the bill with the camera.',
            'photo.mimes' => 'Only a camera photo of the bill can be uploaded.',
            'photo.max' => 'The photo is too large (10 MB at most).',
        ]);

        $file = $data['photo'];
        $upload = new BillUpload(['direction' => 'payable']);
        $upload->file_path = $file->store('bill-uploads/'.now()->format('Y/m'), 'local');
        $upload->original_name = mb_substr($file->getClientOriginalName(), 0, 255);
        $upload->mime = $file->getMimeType();
        $upload->uploaded_at = now();
        $upload->uploaded_by = $request->user()->id;
        $upload->status = 'new';
        $upload->save();

        BillReader::queue($upload);

        return redirect()->route('bill-upload.create')->with('success', 'Bill uploaded at '.$upload->uploaded_at->format('d M Y, h:i A').'. Thank you!');
    }

    /** The photo itself: for the person who uploaded it, or anyone who can see money entries. */
    public function photo(Request $request, BillUpload $upload)
    {
        $user = $request->user();
        abort_unless((int) $upload->uploaded_by === (int) $user->id || $user->canModule('accounts_vouchers', 'show'), 403);
        abort_unless(Storage::disk('local')->exists($upload->file_path), 404);

        return Storage::disk('local')->response($upload->file_path, $upload->original_name, ['Cache-Control' => 'private, max-age=3600']);
    }
}
