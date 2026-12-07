<?php
if (!defined('ABSPATH')) exit;

/** Owner-selected starting hypotheses, not evidence of the organization's existing workforce. */
final class PLA_Setup_Catalog {
    const VERSION='1.0';
    static function register():void {
        PLA_Core::route('/setup-role-catalog','GET',[self::class,'read']);
    }
    private static function role(string $title,string $group,string $dept,string $summary,array $skills,array $duties):array {
        return ['role'=>$title,'group'=>$group,'department'=>$dept,'level'=>'Chuyên gia AI','summary'=>$summary,
            'jd'=>$summary,'sop'=>'Xác nhận mục tiêu và nguồn dữ liệu; thực hiện trong phạm vi được giao; ghi căn cứ, giới hạn, rủi ro và chuyển kết quả qua kiểm định độc lập.',
            'skills'=>$skills,'duties'=>$duties];
    }
    private static function project(string $name,string $description,array $roles):array {
        return ['name'=>$name,'description'=>$description,'team_roles'=>$roles,'on'=>true];
    }
    static function catalog():array {
        $coord=self::role('Điều phối dự án','EXE','Điều phối','Chuyển mục tiêu thành đầu việc, xác định RACI-VS và theo dõi phụ thuộc.',['Lập kế hoạch','Điều phối','Quản trị rủi ro'],['Đề xuất mốc và tiêu chí','Báo thiếu nguồn lực']);
        $quality=self::role('Kiểm định chất lượng','QA','Kiểm định','Đối chiếu bằng chứng và tiêu chí; độc lập với người thực thi cùng tác vụ.',['Kiểm thử','Đối chiếu nguồn','Phản biện'],['Kiểm tra đầu ra','Ghi rõ điều kiện chưa đạt']);
        $data=self::role('Phân tích dữ liệu','DAT','Dữ liệu','Chuẩn hóa số liệu, thiết kế chỉ số và phân biệt dữ kiện với dự báo.',['Phân tích dữ liệu','Báo cáo','Kiểm tra dữ liệu'],['Đối soát nguồn','Trình bày kết quả và độ bất định']);
        $finance=self::role('Phân tích tài chính','FIN','Tài chính','Lập mô hình ngân sách và kịch bản giả định để người có thẩm quyền xem xét.',['Ngân sách','Kịch bản','Đối soát'],['Kiểm tra phép tính','Nêu giả định và sai số']);
        $cx=self::role('Chăm sóc khách hàng','CX','Khách hàng','Thiết kế quy trình tiếp nhận, phản hồi và theo dõi chất lượng chăm sóc.',['CRM','Phân nhóm khách hàng','Kịch bản giao tiếp'],['Đề xuất quy trình','Đo phản hồi']);
        $creative=self::role('Nội dung và thiết kế','CRE','Marketing','Xây dựng nội dung và thiết kế theo bộ nhận diện đã duyệt.',['Biên tập','Thiết kế','Kiểm tra thương hiệu'],['Chuẩn bị bản nháp','Kiểm tra nguồn và quyền sử dụng']);
        $marketing=self::role('Truyền thông và tăng trưởng','MKT','Marketing','Lập chiến dịch, kênh phân phối và thử nghiệm đo lường.',['Kế hoạch truyền thông','Thử nghiệm','Đo lường'],['Đề xuất chiến dịch','Báo cáo hiệu quả']);
        $operations=self::role('Phân tích vận hành','OPS','Vận hành','Chuẩn hóa quy trình, phát hiện điểm nghẽn và đề xuất cải thiện có thể kiểm chứng.',['SOP','Quản lý quy trình','Theo dõi KPI'],['Lập sơ đồ quy trình','Đề xuất kiểm chứng thay đổi']);
        $base=[$coord,$quality,$data,$finance];
        $shared=[$coord['role'],$quality['role'],$data['role']];
        $entries=[];
        $entries['general']=['label'=>'Doanh nghiệp dịch vụ tổng hợp','roles'=>array_merge($base,[$cx,$creative,$marketing,$operations]),
            'projects'=>[self::project('Chuẩn hóa vận hành','Mô tả quy trình, chỉ số và trách nhiệm.',array_merge($shared,[$operations['role']])),
                self::project('Phát triển khách hàng','Nội dung, kênh, chăm sóc và phản hồi.',array_merge($shared,[$cx['role'],$marketing['role'],$creative['role']]))],
            'assumptions'=>['Chưa xác minh quy mô, ngân sách và dữ liệu khách hàng.']];
        $clinic=self::role('Điều phối trải nghiệm bệnh nhân','MED','Chăm sóc','Hỗ trợ nội dung hành chính, lịch hẹn và khảo sát; không chẩn đoán hoặc chỉ định điều trị.',['Hành trình khách hàng','Thông tin hành chính','Bảo mật dữ liệu'],['Đề xuất quy trình lịch hẹn','Chuyển câu hỏi chuyên môn cho bác sĩ']);
        $entries['dental']=['label'=>'Nha khoa / phòng khám','roles'=>array_merge($base,[$cx,$creative,$marketing,$operations,$clinic]),
            'projects'=>[self::project('Truyền thông và nhận diện','Chuẩn bị nội dung và quy trình duyệt bởi người có thẩm quyền.',array_merge($shared,[$creative['role'],$marketing['role']])),
                self::project('CRM và trải nghiệm bệnh nhân','Thiết kế tiếp nhận, nhắc hẹn và phản hồi với dữ liệu giả lập trước.',array_merge($shared,[$cx['role'],$clinic['role']])),
                self::project('Tối ưu vận hành hành chính','Đo thời gian và điểm nghẽn không can thiệp quyết định lâm sàng.',array_merge($shared,[$operations['role'],$finance['role']]))],
            'assumptions'=>['AI chỉ hỗ trợ vận hành và truyền thông; mọi quyết định lâm sàng thuộc người hành nghề có thẩm quyền.','Chưa có dữ liệu bệnh nhân, hồ sơ hay quyền chia sẻ; không nhập dữ liệu nhận dạng khi thử nghiệm.']];
        $retail=self::role('Phân tích danh mục và tồn kho','INV','Thương mại','Phân tích nhu cầu, danh mục và tồn kho từ số liệu được cấp.',['Danh mục','Tồn kho','Dự báo có giả định'],['Kiểm tra số liệu','Đề xuất kịch bản nhập hàng']);
        $commerce=self::role('Vận hành thương mại điện tử','ECOM','Thương mại','Chuẩn hóa listing, quy trình đơn hàng và chất lượng phục vụ.',['Danh mục sản phẩm','Quy trình đơn hàng','Đo chuyển đổi'],['Thiết kế listing','Theo dõi lỗi vận hành']);
        $entries['retail']=['label'=>'Bán lẻ / thương mại điện tử','roles'=>array_merge($base,[$cx,$creative,$marketing,$retail,$commerce]),
            'projects'=>[self::project('Danh mục và tồn kho','Đối soát dữ liệu SKU, nhu cầu và giả định.',array_merge($shared,[$retail['role'],$finance['role']])),
                self::project('Kênh bán hàng và chăm sóc','Tối ưu listing, nội dung và quy trình dịch vụ.',array_merge($shared,[$commerce['role'],$marketing['role'],$creative['role'],$cx['role']]))],
            'assumptions'=>['Chưa có dữ liệu đơn hàng, tồn kho, giá vốn hoặc quyền thao tác gian hàng.']];
        $learning=self::role('Thiết kế chương trình học','EDU','Đào tạo','Chuyển mục tiêu học tập thành chương trình và tài liệu phù hợp trình độ.',['Thiết kế học liệu','Mục tiêu học tập','Đánh giá'],['Tạo bản nháp học liệu','Kiểm tra độ phù hợp']);
        $student=self::role('Trải nghiệm học viên','CX','Học viên','Thiết kế hỗ trợ học viên, phản hồi và theo dõi tiến độ.',['Khảo sát','Chăm sóc','Theo dõi tiến độ'],['Đề xuất quy trình hỗ trợ','Tổng hợp phản hồi']);
        $entries['education']=['label'=>'Giáo dục / đào tạo','roles'=>array_merge($base,[$learning,$student,$creative,$marketing]),
            'projects'=>[self::project('Phát triển học liệu','Thiết kế nội dung, tiêu chí và kiểm thử học liệu.',array_merge($shared,[$learning['role'],$creative['role']])),
                self::project('Trải nghiệm và tuyển sinh','Thiết kế truyền thông, khảo sát và hỗ trợ hành chính học viên.',array_merge($shared,[$student['role'],$marketing['role']]))],
            'assumptions'=>['Chưa xác minh đối tượng học, chuẩn chương trình hoặc dữ liệu cá nhân học viên.']];
        $product=self::role('Phân tích sản phẩm','PROD','Sản phẩm','Tổng hợp nhu cầu và chuyển thành yêu cầu kiểm chứng được.',['Product discovery','PRD','Ưu tiên yêu cầu'],['Đề xuất phạm vi','Ghi giả định và tiêu chí']);
        $dev=self::role('Phát triển phần mềm','DEV','Kỹ thuật','Đề xuất và viết mã theo đặc tả; không tự triển khai production.',['Kiến trúc','Lập trình','Kiểm thử'],['Tạo thay đổi có phiên bản','Báo rủi ro và giới hạn']);
        $sec=self::role('Rà soát an toàn kỹ thuật','SEC','Kỹ thuật','Rà soát quyền, luồng dữ liệu và bằng chứng kiểm thử; không tự nhận chứng nhận bảo mật.',['Threat modeling','Kiểm tra quyền','Rà soát cấu hình'],['Rà soát phạm vi','Đề xuất kiểm thử độc lập']);
        $entries['software']=['label'=>'Phần mềm / sản phẩm số','roles'=>array_merge($base,[$product,$dev,$sec,$cx]),
            'projects'=>[self::project('Phát triển sản phẩm','Xác định yêu cầu, mã nguồn và kiểm thử độc lập.',array_merge($shared,[$product['role'],$dev['role'],$sec['role']])),
                self::project('Vận hành và phản hồi','Theo dõi lỗi, hỗ trợ người dùng và cải thiện sản phẩm.',array_merge($shared,[$cx['role'],$product['role'],$dev['role']]))],
            'assumptions'=>['Chưa xác minh repository, môi trường thử nghiệm, quyền triển khai hoặc ngân sách.']];
        $account=self::role('Quản lý yêu cầu khách hàng','ACC','Dịch vụ','Tổng hợp brief, phạm vi và tiêu chí nghiệm thu hợp đồng dịch vụ.',['Brief','Quản lý phạm vi','Nghiệm thu'],['Chuẩn hóa yêu cầu','Theo dõi thay đổi đã duyệt']);
        $entries['agency']=['label'=>'Marketing / agency sáng tạo','roles'=>array_merge($base,[$account,$creative,$marketing,$cx,$operations]),
            'projects'=>[self::project('Chiến dịch khách hàng','Brief, nội dung, phân phối và kiểm định thương hiệu.',array_merge($shared,[$account['role'],$creative['role'],$marketing['role']])),
                self::project('Quản trị chất lượng dịch vụ','Theo dõi yêu cầu, tiến độ, phản hồi và ngân sách.',array_merge($shared,[$cx['role'],$operations['role'],$finance['role']]))],
            'assumptions'=>['Chưa có brief, tài sản thương hiệu, hợp đồng hay quyền xuất bản.']];
        return $entries;
    }
    static function read($request) {
        $catalog=self::catalog();$id=$request->get_param('industry');
        if($id===null||$id==='')return ['version'=>self::VERSION,'industries'=>array_map(fn($key,$entry)=>['id'=>$key,'label'=>$entry['label'],'roles'=>count($entry['roles']),'projects'=>count($entry['projects'])],array_keys($catalog),array_values($catalog))];
        if(!is_string($id)||!isset($catalog[$id]))return PLA_Core::err('Không tìm thấy ngành mẫu.',404);
        return ['version'=>self::VERSION,'id'=>$id,'basis'=>'curated_starting_hypothesis','template'=>$catalog[$id]];
    }
}
add_action('rest_api_init',[PLA_Setup_Catalog::class,'register']);
