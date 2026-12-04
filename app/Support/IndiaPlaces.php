<?php

namespace App\Support;

/** States and union territories of India with their main cities and industrial towns, for Lead Finder. Other cities can be typed in. */
class IndiaPlaces
{
    public const STATES = [
        'Andhra Pradesh' => ['Visakhapatnam', 'Vijayawada', 'Guntur', 'Nellore', 'Kurnool', 'Tirupati', 'Kakinada', 'Rajahmundry', 'Anantapur', 'Kadapa', 'Eluru', 'Ongole'],
        'Arunachal Pradesh' => ['Itanagar', 'Naharlagun', 'Pasighat'],
        'Assam' => ['Guwahati', 'Dibrugarh', 'Silchar', 'Jorhat', 'Tezpur', 'Nagaon', 'Tinsukia', 'Bongaigaon'],
        'Bihar' => ['Patna', 'Gaya', 'Muzaffarpur', 'Bhagalpur', 'Darbhanga', 'Purnia', 'Begusarai', 'Hajipur', 'Ara'],
        'Chhattisgarh' => ['Raipur', 'Bhilai', 'Durg', 'Bilaspur', 'Korba', 'Rajnandgaon', 'Raigarh'],
        'Goa' => ['Panaji', 'Margao', 'Vasco da Gama', 'Mapusa', 'Ponda', 'Verna'],
        'Gujarat' => ['Ahmedabad', 'Surat', 'Vadodara', 'Rajkot', 'Bhavnagar', 'Jamnagar', 'Gandhinagar', 'Anand', 'Vapi', 'Ankleshwar', 'Bharuch', 'Morbi', 'Mehsana', 'Junagadh', 'Valsad', 'Navsari', 'Kalol', 'Sanand'],
        'Haryana' => ['Gurugram', 'Faridabad', 'Panipat', 'Sonipat', 'Ambala', 'Karnal', 'Hisar', 'Rohtak', 'Yamunanagar', 'Bahadurgarh', 'Rewari', 'Manesar', 'Bawal'],
        'Himachal Pradesh' => ['Baddi', 'Shimla', 'Solan', 'Nalagarh', 'Parwanoo', 'Kala Amb', 'Una', 'Dharamshala'],
        'Jharkhand' => ['Ranchi', 'Jamshedpur', 'Dhanbad', 'Bokaro', 'Hazaribagh', 'Deoghar', 'Giridih'],
        'Karnataka' => ['Bengaluru', 'Mysuru', 'Mangaluru', 'Hubballi', 'Dharwad', 'Belagavi', 'Kalaburagi', 'Davanagere', 'Ballari', 'Tumakuru', 'Shivamogga', 'Hosur Road', 'Bidar'],
        'Kerala' => ['Kochi', 'Thiruvananthapuram', 'Kozhikode', 'Thrissur', 'Kollam', 'Kannur', 'Palakkad', 'Alappuzha', 'Malappuram', 'Kottayam'],
        'Madhya Pradesh' => ['Indore', 'Bhopal', 'Jabalpur', 'Gwalior', 'Ujjain', 'Dewas', 'Pithampur', 'Sagar', 'Ratlam', 'Satna', 'Rewa', 'Mandideep'],
        'Maharashtra' => ['Mumbai', 'Pune', 'Nagpur', 'Thane', 'Nashik', 'Aurangabad', 'Navi Mumbai', 'Bhiwandi', 'Vasai-Virar', 'Kalyan', 'Solapur', 'Kolhapur', 'Sangli', 'Satara', 'Ahmednagar', 'Jalgaon', 'Amravati', 'Akola', 'Latur', 'Palghar', 'Tarapur', 'Chakan', 'Ambernath'],
        'Manipur' => ['Imphal'],
        'Meghalaya' => ['Shillong', 'Byrnihat'],
        'Mizoram' => ['Aizawl'],
        'Nagaland' => ['Dimapur', 'Kohima'],
        'Odisha' => ['Bhubaneswar', 'Cuttack', 'Rourkela', 'Berhampur', 'Sambalpur', 'Balasore', 'Jharsuguda'],
        'Punjab' => ['Ludhiana', 'Amritsar', 'Jalandhar', 'Mohali', 'Patiala', 'Bathinda', 'Rajpura', 'Phagwara', 'Hoshiarpur', 'Mandi Gobindgarh', 'Derabassi'],
        'Rajasthan' => ['Jaipur', 'Jodhpur', 'Udaipur', 'Kota', 'Ajmer', 'Bikaner', 'Bhilwara', 'Alwar', 'Bhiwadi', 'Neemrana', 'Sikar', 'Pali'],
        'Sikkim' => ['Gangtok', 'Rangpo'],
        'Tamil Nadu' => ['Chennai', 'Coimbatore', 'Madurai', 'Tiruchirappalli', 'Salem', 'Tiruppur', 'Erode', 'Tirunelveli', 'Vellore', 'Hosur', 'Thoothukudi', 'Karur', 'Namakkal', 'Sriperumbudur', 'Dindigul'],
        'Telangana' => ['Hyderabad', 'Secunderabad', 'Warangal', 'Karimnagar', 'Nizamabad', 'Khammam', 'Medak', 'Sangareddy', 'Patancheru', 'Jeedimetla'],
        'Tripura' => ['Agartala'],
        'Uttar Pradesh' => ['Lucknow', 'Kanpur', 'Noida', 'Greater Noida', 'Ghaziabad', 'Agra', 'Varanasi', 'Meerut', 'Prayagraj', 'Bareilly', 'Aligarh', 'Moradabad', 'Gorakhpur', 'Saharanpur', 'Mathura', 'Firozabad', 'Jhansi'],
        'Uttarakhand' => ['Dehradun', 'Haridwar', 'Rudrapur', 'Roorkee', 'Haldwani', 'Kashipur', 'Sitarganj', 'Pantnagar'],
        'West Bengal' => ['Kolkata', 'Howrah', 'Durgapur', 'Asansol', 'Siliguri', 'Kharagpur', 'Haldia', 'Bardhaman', 'Kalyani'],
        'Andaman and Nicobar Islands' => ['Port Blair'],
        'Chandigarh' => ['Chandigarh'],
        'Dadra and Nagar Haveli and Daman and Diu' => ['Silvassa', 'Daman', 'Diu'],
        'Delhi' => ['New Delhi', 'Okhla', 'Narela', 'Bawana', 'Mayapuri', 'Naraina', 'Wazirpur', 'Mundka', 'Patparganj'],
        'Jammu and Kashmir' => ['Jammu', 'Srinagar', 'Kathua', 'Samba'],
        'Ladakh' => ['Leh'],
        'Lakshadweep' => ['Kavaratti'],
        'Puducherry' => ['Puducherry', 'Karaikal'],
    ];
}
