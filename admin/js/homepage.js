/* Studio Sentry → Homepage editor (carried over from Center Stage theme 1.3.0): media pickers,
   character counts, link pickers, show/hide. */
jQuery(function($){
  /* After a photo is chosen: its real size against the recommended one (same wording as the PHP check) */
  function sizeCheck(wrap,a){
    var box=wrap.find(".shp-size");if(!box.length||!a.width)return;
    box.find(".shp-size-check").remove();
    var w=a.width,h=a.height,b=a.filesizeInBytes||0,d=box.data(),out=[];
    if(w<d.minw||h<d.minh)out.push("It is smaller than recommended and may look blurry on large screens.");
    if(h>w)out.push("It is a tall (portrait) photo, so the top and bottom will be cut off. A landscape photo works better here.");
    if(b>d.kb*1024*2)out.push("It is a large file, which slows the page down. Save it about "+d.w+" px wide as a JPG (80% quality) or WebP.");
    var sz=b?(b>=1048576?(b/1048576).toFixed(1)+" MB":Math.round(b/1024)+" KB"):"";
    var line="Your photo: "+w+" \u00d7 "+h+" px"+(sz?", "+sz:"")+".";
    box.append($("<div>").addClass("shp-size-check "+(out.length?"is-warn":"is-ok")).text((out.length?"":"\u2713 ")+line+" "+(out.length?out.join(" "):"Good size.")));
  }
  /* Sections open and close; which ones are closed is remembered in this browser */
  var CK="sentry_home_closed";
  function closedList(){try{return JSON.parse(localStorage.getItem(CK)||"[]");}catch(e){return [];}}
  function saveClosed(){var c=[];$(".shp-admin .card.is-collapsed .shp-collapse").each(function(){c.push($(this).data("key"));});try{localStorage.setItem(CK,JSON.stringify(c));}catch(e){}}
  function setOpen(card,open){card.toggleClass("is-collapsed",!open);card.find(".shp-collapse").attr("aria-expanded",open?"true":"false");}
  $(function(){var c=closedList();$(".shp-admin .shp-collapse").each(function(){if(c.indexOf($(this).data("key"))>-1)setOpen($(this).closest(".card"),false);});});
  $(document).on("click",".shp-collapse",function(e){e.preventDefault();var card=$(this).closest(".card");setOpen(card,card.hasClass("is-collapsed"));saveClosed();});
  $(document).on("click",".shp-all",function(e){e.preventDefault();var open=$(this).data("open")==1;$(".shp-admin .card").each(function(){if($(this).find(".shp-collapse").length)setOpen($(this),open);});saveClosed();});
  /* Floating save bar: say when there are changes not saved yet, and warn before leaving with them */
  var dirty=false;
  $(document).on("input change",".shp-admin form :input",function(){if(this.name&&this.name!=="sentry_place"&&!dirty){dirty=true;$(".shp-dirty").text("You have changes that are not saved yet.");$(".shp-savebar").addClass("is-dirty");}});
  $(document).on("submit",".shp-admin form",function(){dirty=false;});
  $(window).on("beforeunload",function(){if(dirty)return "You have changes that are not saved yet.";});
  $(document).on("click",".shp-pick",function(e){
    e.preventDefault();
    var btn=$(this),wrap=btn.closest(".shp-media"),type=btn.data("type")||"image";
    var frame=wp.media({title:"Choose "+type,library:{type:type},multiple:false});
    frame.on("select",function(){
      var a=frame.state().get("selection").first().toJSON();
      wrap.find("input[type=hidden]").val(a.id).trigger("change");
      var p=wrap.find(".preview").empty();
      if(type==="video"){p.append($("<video muted playsinline preload=\"metadata\">").attr("src",a.url));}
      else{var u=(a.sizes&&a.sizes.medium)?a.sizes.medium.url:a.url;p.append($("<img>").attr("src",u));sizeCheck(wrap,a);}
      $(document).trigger("shp-media-picked",[wrap,a,type]);   /* add-ons react to a pick */
    });
    frame.open();
  });
  $(document).on("click",".shp-clear",function(e){
    e.preventDefault();var wrap=$(this).closest(".shp-media");
    wrap.find("input[type=hidden]").val(0).trigger("change");wrap.find(".preview").empty().text("none");wrap.find(".shp-size-check").remove();
  });
  /* Character counts under every text box with a limit */
  function count(inp){
    var max=parseInt(inp.attr("maxlength"),10),n=(inp.val()||"").length,c=inp.next(".shp-count");
    if(!max||!c.length)return;
    c.text(n+" / "+max+" characters").toggleClass("is-near",n>=max*0.85&&n<max).toggleClass("is-full",n>=max);
  }
  $(document).on("input change",".shp-admin input[maxlength]",function(){count($(this));});
  $(".shp-admin input[maxlength]").each(function(){count($(this));});
  /* Button link: pick a page, or "Other web address" to type one */
  function syncLink(sel){
    var box=sel.closest(".shp-link"),inp=box.find("input"),v=sel.val();
    if(v==="__custom"){inp.prop("hidden",false);if(inp.val().charAt(0)==="/")inp.val("");inp.trigger("focus");}
    else{inp.prop("hidden",true).val(v);}
  }
  $(document).on("change",".shp-link select",function(){syncLink($(this));});
  /* Show / hide a section */
  $(document).on("change",".shp-show input",function(){
    $(this).closest(".card").toggleClass("is-hidden-sec",!this.checked);
  });
});
